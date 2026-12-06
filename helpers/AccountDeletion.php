<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Account deletion in two steps: schedule() starts a grace period (cancel() undoes it),
 * then run() removes the user and everything they own once it is over. Before that,
 * archive() keeps a few anonymous, non-personal facts (liked quotes, coarse usage numbers).
 */
final class AccountDeletion
{
    /** Child tables that have no user_id column: removed through their parent. */
    private const CHILDREN = [
        'DELETE l FROM m_w_block_logs l JOIN m_w_daily_blocks b ON b.id = l.block_id WHERE b.user_id = ?',
        'DELETE l FROM m_w_template_logs l JOIN m_w_template_blocks b ON b.id = l.template_block_id WHERE b.user_id = ?',
        'DELETE q FROM m_w_book_quotes q JOIN m_w_books b ON b.id = q.book_id WHERE b.user_id = ?',
        'DELETE m FROM m_w_milestones m JOIN m_w_projects p ON p.id = m.project_id WHERE p.user_id = ?',
        'DELETE t FROM m_w_tasks t JOIN m_w_projects p ON p.id = t.project_id WHERE p.user_id = ?',
    ];

    /** Starts the grace period; keeps the existing date if one is already running. Returns the date. */
    public static function schedule(\PDO $db, int $userId, int $graceDays): string
    {
        $db->prepare(
            'UPDATE m_w_users
             SET deletion_requested_at = NOW(), deletion_scheduled_at = DATE_ADD(NOW(), INTERVAL ? DAY)
             WHERE id = ? AND deletion_scheduled_at IS NULL'
        )->execute([$graceDays, $userId]);

        return (string)self::scheduledAt($db, $userId);
    }

    /** Cancels a scheduled deletion. */
    public static function cancel(\PDO $db, int $userId): void
    {
        $db->prepare('UPDATE m_w_users SET deletion_requested_at = NULL, deletion_scheduled_at = NULL WHERE id = ?')
           ->execute([$userId]);
    }

    /** Scheduled deletion date (server time), or null. Null too if the migration hasn't been run. */
    public static function scheduledAt(\PDO $db, int $userId): ?string
    {
        try {
            $stmt = $db->prepare('SELECT deletion_scheduled_at FROM m_w_users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $value = $stmt->fetchColumn();
        } catch (\Throwable) {
            return null;
        }
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Deletes every account whose grace period is over. Returns how many were removed. */
    public static function purgeDue(\PDO $db): int
    {
        $ids = $db->query(
            'SELECT id FROM m_w_users WHERE deletion_scheduled_at IS NOT NULL AND deletion_scheduled_at <= NOW()'
        )->fetchAll(\PDO::FETCH_COLUMN);

        $done = 0;
        foreach ($ids as $id) {
            try {
                self::run($db, (int)$id);
                $done++;
            } catch (\Throwable $e) {
                error_log('AccountDeletion: user ' . $id . ' not purged: ' . $e->getMessage());
            }
        }
        return $done;
    }

    /**
     * Keeps only what cannot identify anyone: which quotes were liked (text + how many accounts
     * liked them) and one coarse stats row (months, modules, counts). Never a user id, name or email.
     * A failure here is logged but never blocks the deletion itself.
     */
    private static function archive(\PDO $db, int $userId): void
    {
        try {
            $db->prepare(
                'INSERT INTO m_w_anon_quote_likes (quote_key, text, source, likes)
                 SELECT quote_key, text, source, 1 FROM m_w_quote_likes WHERE user_id = ?
                 ON DUPLICATE KEY UPDATE likes = likes + 1'
            )->execute([$userId]);

            $joined = $db->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m-01') FROM m_w_users WHERE id = ?");
            $joined->execute([$userId]);

            $done = $db->prepare(
                "SELECT COUNT(*) FROM m_w_template_logs l
                 JOIN m_w_template_blocks b ON b.id = l.template_block_id
                 WHERE b.user_id = ? AND l.status = 'done'"
            );
            $done->execute([$userId]);

            $liked = $db->prepare('SELECT COUNT(*) FROM m_w_quote_likes WHERE user_id = ?');
            $liked->execute([$userId]);

            $modules = Modules::load($db, $userId) ?? Modules::ALL;

            $db->prepare(
                "INSERT INTO m_w_deleted_accounts_stats (joined_month, deleted_month, modules, blocks_done, quotes_liked)
                 VALUES (?, DATE_FORMAT(NOW(), '%Y-%m-01'), ?, ?, ?)"
            )->execute([
                $joined->fetchColumn() ?: null,
                json_encode(array_values($modules)),
                (int)$done->fetchColumn(),
                (int)$liked->fetchColumn(),
            ]);
        } catch (\Throwable $e) {
            error_log('AccountDeletion: archive skipped: ' . $e->getMessage());
        }
    }

    public static function run(\PDO $db, int $userId): void
    {
        // Every m_w_ table that carries a user_id (so a table added later is covered too).
        $tables = $db->query(
            "SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'user_id' AND TABLE_NAME LIKE 'm\\_w\\_%'"
        )->fetchAll(\PDO::FETCH_COLUMN);

        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        $db->beginTransaction();
        try {
            self::archive($db, $userId); // inside the transaction: rolled back too if the deletion fails
            foreach (self::CHILDREN as $sql) {
                try {
                    $db->prepare($sql)->execute([$userId]);
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '42S02') throw $e; // table missing (migration not run): nothing to delete
                }
            }
            foreach ($tables as $table) {
                if (!preg_match('/^m_w_[a-z0-9_]+$/', (string)$table)) continue;
                $db->prepare("DELETE FROM `$table` WHERE user_id = ?")->execute([$userId]);
            }
            $db->prepare('DELETE FROM m_w_users WHERE id = ?')->execute([$userId]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        } finally {
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
