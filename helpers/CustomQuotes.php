<?php
declare(strict_types=1);

namespace Helpers;

/** The user's own typed-in quotes (table m_w_custom_quotes, see database/migrations/2026_12_custom_quotes.sql). */
final class CustomQuotes
{
    public const MAX_PER_USER = 500;
    public const MAX_LENGTH   = 1000;

    public static function add(\PDO $db, int $uid, string $text, string $source): int
    {
        $count = $db->prepare('SELECT COUNT(*) FROM m_w_custom_quotes WHERE user_id = ?');
        $count->execute([$uid]);
        if ((int)$count->fetchColumn() >= self::MAX_PER_USER) {
            Response::error('Trop de citations enregistrées (500 maximum).', 422);
        }

        $db->prepare('INSERT INTO m_w_custom_quotes (user_id, text, source) VALUES (?, ?, ?)')
           ->execute([$uid, trim($text), mb_substr(trim($source), 0, 255)]);
        return (int)$db->lastInsertId();
    }

    public static function delete(\PDO $db, int $uid, int $id): void
    {
        $db->prepare('DELETE FROM m_w_custom_quotes WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    }

    /** @return list<array{id: int, text: string, source: string, liked_at: string}> newest first */
    public static function all(\PDO $db, int $uid): array
    {
        try {
            $stmt = $db->prepare(
                'SELECT id, text, source, created_at AS liked_at
                 FROM m_w_custom_quotes WHERE user_id = ? ORDER BY created_at DESC, id DESC'
            );
            $stmt->execute([$uid]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            return []; // table not migrated yet: the list still works without them
        }
    }

    public static function count(\PDO $db, int $uid): int
    {
        $stmt = $db->prepare('SELECT COUNT(*) FROM m_w_custom_quotes WHERE user_id = ?');
        $stmt->execute([$uid]);
        return (int)$stmt->fetchColumn();
    }

    /** The quote at position $offset, oldest first. */
    public static function at(\PDO $db, int $uid, int $offset): ?array
    {
        $stmt = $db->prepare(
            'SELECT text, source FROM m_w_custom_quotes WHERE user_id = ? ORDER BY id LIMIT 1 OFFSET ' . max(0, $offset)
        );
        $stmt->execute([$uid]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
