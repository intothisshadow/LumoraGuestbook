/**
 * Drives the staged update pipeline from the client side: starts a
 * session (GitHub release or uploaded ZIP), then calls one AJAX stage at
 * a time so progress is visible, rather than one long request the admin
 * has to just wait out.
 */
(function () {
    'use strict';

    var STAGES = ['preflight', 'download', 'verify', 'backup', 'extract', 'validate', 'replace', 'migrate', 'cleanup'];
    var STAGE_LABELS = {
        preflight: 'Checking environment',
        download: 'Downloading release',
        verify: 'Verifying archive',
        backup: 'Backing up config & database',
        extract: 'Extracting archive',
        validate: 'Validating release contents',
        replace: 'Replacing application files',
        migrate: 'Running database migrations',
        cleanup: 'Cleaning up'
    };

    var csrfToken = document.getElementById('lgba-csrf-token').value;
    var progressPanel = document.getElementById('lgba-update-progress');
    var progressList = document.getElementById('lgba-update-stage-list');
    var progressLog = document.getElementById('lgba-update-log');
    var resultBox = document.getElementById('lgba-update-result');
    var backupCompleted = false;
    var pendingResumeIndex = 0;

    // ── Release source tabs (GitHub / Manual Update) ──────────────────────
    var sourceTabs = document.querySelectorAll('[data-lgba-source-tab]');
    sourceTabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            var target = tab.getAttribute('data-lgba-source-tab');

            sourceTabs.forEach(function (t) {
                var active = t === tab;
                t.classList.toggle('lgba-active', active);
                t.setAttribute('aria-selected', active ? 'true' : 'false');
            });

            document.querySelectorAll('[data-lgba-source-panel]').forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-lgba-source-panel') !== target;
            });
        });
    });

    function post(url, formData) {
        return fetch(url, { method: 'POST', body: formData }).then(function (r) { return r.json(); });
    }

    function csrfBody(extra) {
        var fd = new FormData();
        fd.append('csrf_token', csrfToken);
        for (var key in extra) {
            if (Object.prototype.hasOwnProperty.call(extra, key)) {
                fd.append(key, extra[key]);
            }
        }
        return fd;
    }

    function appendLog(line) {
        var p = document.createElement('div');
        p.textContent = line;
        progressLog.appendChild(p);
        progressLog.scrollTop = progressLog.scrollHeight;
    }

    function renderStageList() {
        progressList.innerHTML = '';
        STAGES.forEach(function (stage) {
            var li = document.createElement('li');
            li.id = 'lgba-stage-' + stage;
            li.className = 'lgba-stage-pending';
            li.textContent = STAGE_LABELS[stage];
            progressList.appendChild(li);
        });
    }

    function setStageState(stage, state) {
        var li = document.getElementById('lgba-stage-' + stage);
        if (li) {
            li.className = 'lgba-stage-' + state;
        }
    }

    function showResult(success, message) {
        resultBox.className = 'lgba-alert ' + (success ? 'lgba-alert-success' : 'lgba-alert-error');
        resultBox.textContent = message;
        resultBox.hidden = false;
    }

    function showRecoveryButtons() {
        var wrap = document.getElementById('lgba-update-recovery');
        wrap.hidden = false;
        document.getElementById('lgba-resume-btn').hidden = false;
        document.getElementById('lgba-rollback-btn').hidden = !backupCompleted;
    }

    /**
     * Called on page load when an orphaned/stuck lock file already exists
     * (e.g. the admin closed the tab mid-update). Re-renders the stage
     * list showing what already completed, so Resume can pick up with
     * runStage() at the right index instead of restarting from scratch —
     * each stage is safe to re-run (download/verify skip already-fetched
     * files, replace/migrate are idempotent), so retrying a failed stage
     * in place is also safe.
     */
    function resumeFromLock(lock) {
        progressPanel.hidden = false;
        resultBox.hidden = true;
        renderStageList();
        progressLog.innerHTML = '';

        var lastIndex = lock.last_stage ? STAGES.indexOf(lock.last_stage) : -1;
        for (var i = 0; i <= lastIndex; i++) {
            setStageState(STAGES[i], 'done');
        }

        backupCompleted = lastIndex >= STAGES.indexOf('backup');

        if (lock.failed_stage && STAGES.indexOf(lock.failed_stage) >= 0) {
            pendingResumeIndex = STAGES.indexOf(lock.failed_stage);
            setStageState(STAGES[pendingResumeIndex], 'failed');
            appendLog('Previous attempt failed at: ' + STAGE_LABELS[STAGES[pendingResumeIndex]] + '. Click Resume to retry.');
        } else {
            pendingResumeIndex = lastIndex + 1;
            appendLog('An update session is already in progress. Click Resume to continue from: '
                + (STAGE_LABELS[STAGES[pendingResumeIndex]] || 'the start') + '.');
        }

        showRecoveryButtons();
    }

    function runStage(index) {
        if (index >= STAGES.length) {
            showResult(true, 'Update complete!');
            setTimeout(function () { window.location.reload(); }, 1500);
            return;
        }

        var stage = STAGES[index];
        setStageState(stage, 'active');
        appendLog('Running: ' + STAGE_LABELS[stage] + '...');

        post('ajax_update_perform.php', csrfBody({ do: 'stage', stage: stage })).then(function (result) {
            if (!result.success) {
                setStageState(stage, 'failed');
                appendLog('FAILED: ' + result.message);
                showResult(false, 'Update failed at "' + STAGE_LABELS[stage] + '": ' + result.message);
                showRecoveryButtons();
                return;
            }

            setStageState(stage, 'done');
            appendLog(result.message);

            if (stage === 'backup') {
                backupCompleted = true;
            }

            runStage(index + 1);
        }).catch(function (err) {
            setStageState(stage, 'failed');
            appendLog('FAILED: ' + err.message);
            showResult(false, 'Update failed at "' + STAGE_LABELS[stage] + '" due to a network error.');
            showRecoveryButtons();
        });
    }

    function beginPipeline() {
        progressPanel.hidden = false;
        resultBox.hidden = true;
        document.getElementById('lgba-update-recovery').hidden = true;
        backupCompleted = false;
        renderStageList();
        progressLog.innerHTML = '';
        runStage(0);
    }

    var confirmCheckbox = document.getElementById('lgba-update-confirm');
    var githubButton = document.getElementById('lgba-update-github-btn');
    if (confirmCheckbox && githubButton) {
        confirmCheckbox.addEventListener('change', function () {
            githubButton.disabled = !confirmCheckbox.checked;
        });
    }

    if (githubButton) {
        githubButton.addEventListener('click', function () {
            appendLogSafe();
            post('ajax_update_perform.php', csrfBody({ do: 'begin' })).then(function (result) {
                if (!result.success) {
                    showResult(false, result.message);
                    progressPanel.hidden = false;
                    return;
                }
                beginPipeline();
            });
        });
    }

    var uploadForm = document.getElementById('lgba-update-upload-form');
    if (uploadForm) {
        uploadForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var fileInput = document.getElementById('lgba-update-upload-file');
            if (!fileInput.files.length) {
                return;
            }

            var fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('archive', fileInput.files[0]);

            post('ajax_update_upload.php', fd).then(function (result) {
                if (!result.success) {
                    showResult(false, result.message);
                    progressPanel.hidden = false;
                    return;
                }
                beginPipeline();
            });
        });
    }

    var resumeButton = document.getElementById('lgba-resume-btn');
    if (resumeButton) {
        resumeButton.addEventListener('click', function () {
            resultBox.hidden = true;
            runStage(pendingResumeIndex);
        });
    }

    var rollbackButton = document.getElementById('lgba-rollback-btn');
    if (rollbackButton) {
        rollbackButton.addEventListener('click', function () {
            post('ajax_update_perform.php', csrfBody({ do: 'rollback' })).then(function (result) {
                showResult(result.success, result.message);
                if (result.success) {
                    setTimeout(function () { window.location.reload(); }, 1500);
                }
            });
        });
    }

    var abortButton = document.getElementById('lgba-abort-btn');
    if (abortButton) {
        abortButton.addEventListener('click', function () {
            post('ajax_update_perform.php', csrfBody({ do: 'abort' })).then(function (result) {
                showResult(result.success, result.message);
                setTimeout(function () { window.location.reload(); }, 1500);
            });
        });
    }

    function appendLogSafe() {
        if (progressLog) {
            progressLog.innerHTML = '';
        }
    }

    var checkButton = document.getElementById('lgba-update-check-btn');
    if (checkButton) {
        checkButton.addEventListener('click', function () {
            checkButton.disabled = true;
            checkButton.textContent = 'Checking...';
            post('ajax_update_check.php', csrfBody({})).then(function () {
                window.location.reload();
            });
        });
    }

    var redownloadButton = document.getElementById('lgba-redownload-btn');
    var redownloadResult = document.getElementById('lgba-redownload-result');
    if (redownloadButton && redownloadResult) {
        redownloadButton.addEventListener('click', function () {
            redownloadButton.disabled = true;
            redownloadButton.textContent = 'Downloading...';
            post('ajax_update_perform.php', csrfBody({ do: 'redownload' })).then(function (result) {
                redownloadButton.disabled = false;
                redownloadButton.textContent = 'Re-download Release';
                var incompatible = result.success && result.min_php && !result.php_compatible;
                redownloadResult.className = 'lgba-alert ' + (!result.success ? 'lgba-alert-error' : (incompatible ? 'lgba-alert-warning' : 'lgba-alert-success'));
                if (result.success) {
                    var text = 'Downloaded v' + result.version + ' (' + (result.size / 1024 / 1024).toFixed(1) + ' MB) in ' + result.seconds + 's. SHA-256: ' + result.sha256;
                    if (result.min_php) {
                        text += incompatible
                            ? '. Requires PHP ' + result.min_php + '+ — this server does not meet that yet, do not install until PHP is upgraded.'
                            : '. Requires PHP ' + result.min_php + '+ (compatible with this server).';
                    }
                    redownloadResult.textContent = text;
                } else {
                    redownloadResult.textContent = result.message;
                }
                redownloadResult.hidden = false;
            });
        });
    }

    var fullBackupButton = document.getElementById('lgba-full-backup-btn');
    var fullBackupResult = document.getElementById('lgba-full-backup-result');
    if (fullBackupButton && fullBackupResult) {
        fullBackupButton.addEventListener('click', function () {
            fullBackupButton.disabled = true;
            fullBackupButton.textContent = 'Backing up...';
            post('ajax_update_perform.php', csrfBody({ do: 'full_backup' })).then(function (result) {
                if (!result.success) {
                    fullBackupButton.disabled = false;
                    fullBackupButton.textContent = 'Create Backup Now';
                    fullBackupResult.className = 'lgba-alert lgba-alert-error';
                    fullBackupResult.textContent = result.message || 'Backup failed.';
                    fullBackupResult.hidden = false;
                    return;
                }
                window.location.reload();
            });
        });
    }

    document.querySelectorAll('.lgba-delete-backup-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!window.confirm('Delete backup "' + button.dataset.filename + '"? This cannot be undone.')) {
                return;
            }
            post('ajax_update_perform.php', csrfBody({ do: 'delete_backup', filename: button.dataset.filename })).then(function () {
                window.location.reload();
            });
        });
    });

    if (window.LGBA_UPDATE_LOCK) {
        resumeFromLock(window.LGBA_UPDATE_LOCK);
    }
})();
