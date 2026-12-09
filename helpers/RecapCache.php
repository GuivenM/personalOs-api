<?php
declare(strict_types=1);

namespace Helpers;

/** Finished months never change: their recap is generated once, then reused. */
final class RecapCache
{
    public static function get(\PDO $db, int $userId, string $month, string $lang): ?array
    {
        try {
            $stmt = $db->prepare('SELECT payload FROM m_w_recaps WHERE user_id = ? AND month = ? AND lang = ? LIMIT 1');
            $stmt->execute([$userId, $month, $lang]);
            $raw = $stmt->fetchColumn();
        } catch (\Throwable) {
            return null; // table not migrated yet
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : null;
    }

    public static function put(\PDO $db, int $userId, string $month, string $lang, array $payload): void
    {
        try {
            $db->prepare(
                'INSERT INTO m_w_recaps (user_id, month, lang, payload) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE payload = VALUES(payload), created_at = CURRENT_TIMESTAMP'
            )->execute([$userId, $month, $lang, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
        } catch (\Throwable) {
            // Not fatal: the recap just won't be cached.
        }
    }

    /** A day of that month was changed after the fact: its saved recap is out of date. */
    public static function forget(\PDO $db, int $userId, string $month): void
    {
        try {
            $db->prepare('DELETE FROM m_w_recaps WHERE user_id = ? AND month = ?')->execute([$userId, $month]);
        } catch (\Throwable) {
            // table not migrated yet: nothing cached
        }
    }
}
