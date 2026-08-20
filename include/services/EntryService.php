<?php

declare(strict_types=1);

/**
 * Guestbook entry CRUD, pagination, approval, and admin replies.
 *
 * @package LumoraGuestbook
 * @subpackage Core
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

namespace LumoraGuestbook\Services;

use LumoraGuestbook\Db\GuestbookDB;

final class EntryService
{
    private function __construct()
    {
    }

    /**
     * @param array{name: string, email: ?string, website: ?string, message: string, is_private: bool, ip_address: ?string, user_agent: ?string} $data
     */
    public static function create(array $data): int
    {
        GuestbookDB::query(
            'INSERT INTO lgb_entries
                (name, email, website, message, is_private, is_approved, ip_address, user_agent, created_at)
             VALUES
                (:name, :email, :website, :message, :is_private, :is_approved, :ip_address, :user_agent, :created_at)',
            [
                'name' => $data['name'],
                'email' => $data['email'],
                'website' => $data['website'],
                'message' => $data['message'],
                'is_private' => $data['is_private'] ? 1 : 0,
                'is_approved' => GuestbookConfig::getBool('require_approval') ? 0 : 1,
                'ip_address' => $data['ip_address'],
                'user_agent' => $data['user_agent'],
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]
        );

        return (int) GuestbookDB::lastInsertId();
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int, pages: int, page: int}
     */
    public static function listApproved(int $page, int $perPage): array
    {
        return self::paginate('WHERE is_approved = 1', $page, $perPage);
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int, pages: int, page: int}
     */
    public static function listPendingApproval(int $page, int $perPage): array
    {
        return self::paginate('WHERE is_approved = 0', $page, $perPage);
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int, pages: int, page: int}
     */
    public static function listAll(int $page, int $perPage): array
    {
        return self::paginate('', $page, $perPage);
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int, pages: int, page: int}
     */
    private static function paginate(string $whereSql, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        $total = (int) GuestbookDB::query("SELECT COUNT(*) AS c FROM lgb_entries $whereSql")
            ->fetch()['c'];

        $pages = (int) max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT * FROM lgb_entries $whereSql ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
        $statement = \LumoraGuestbook\Db\GuestbookDB::connection()->prepare($sql);

        $statement->bindValue('limit', $perPage, \PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, \PDO::PARAM_INT);
        $statement->execute();

        return [
            'entries' => $statement->fetchAll(),
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $row = GuestbookDB::query('SELECT * FROM lgb_entries WHERE id = :id', ['id' => $id])->fetch();

        return $row === false ? null : $row;
    }

    public static function approve(int $id): void
    {
        GuestbookDB::query('UPDATE lgb_entries SET is_approved = 1 WHERE id = :id', ['id' => $id]);
    }

    public static function delete(int $id): void
    {
        GuestbookDB::query('DELETE FROM lgb_entries WHERE id = :id', ['id' => $id]);
    }

    public static function reply(int $id, string $reply): void
    {
        GuestbookDB::query(
            'UPDATE lgb_entries SET reply = :reply, replied_at = :replied_at WHERE id = :id',
            ['reply' => $reply, 'replied_at' => gmdate('Y-m-d H:i:s'), 'id' => $id]
        );
    }

    public static function countPendingApproval(): int
    {
        return (int) GuestbookDB::query('SELECT COUNT(*) AS c FROM lgb_entries WHERE is_approved = 0')
            ->fetch()['c'];
    }
}
