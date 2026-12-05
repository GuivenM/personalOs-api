<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Liked quotes (table m_w_quote_likes, see database/migrations/2026_12_quote_likes.sql).
 * Every read is forgiving: if the migration hasn't been applied yet, the dashboard
 * keeps working and simply shows nothing as liked.
 */
final class QuoteLikes
{
    /** Stable identity of a quote: same text → same key, whatever the spacing or case. */
    public static function key(string $text): string
    {
        $norm = mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $text)));
        return sha1($norm);
    }

    public static function isLiked(\PDO $db, int $uid, string $key): bool
    {
        try {
            $stmt = $db->prepare('SELECT 1 FROM m_w_quote_likes WHERE user_id = ? AND quote_key = ? LIMIT 1');
            $stmt->execute([$uid, $key]);
            return (bool)$stmt->fetchColumn();
        } catch (\PDOException $e) {
            return false;
        }
    }

    /** Idempotent: liking twice keeps a single row. */
    public static function like(\PDO $db, int $uid, string $text, string $source): string
    {
        $text   = trim($text);
        $source = mb_substr(trim($source), 0, 255);
        $key    = self::key($text);
        $db->prepare('INSERT IGNORE INTO m_w_quote_likes (user_id, quote_key, text, source) VALUES (?, ?, ?, ?)')
           ->execute([$uid, $key, $text, $source]);
        return $key;
    }

    public static function unlike(\PDO $db, int $uid, string $key): void
    {
        $db->prepare('DELETE FROM m_w_quote_likes WHERE user_id = ? AND quote_key = ?')->execute([$uid, $key]);
    }

    /** @return list<array{key: string, text: string, source: string, liked_at: string}> */
    public static function all(\PDO $db, int $uid): array
    {
        $stmt = $db->prepare(
            'SELECT quote_key AS `key`, text, source, created_at AS liked_at
             FROM m_w_quote_likes WHERE user_id = ? ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([$uid]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
