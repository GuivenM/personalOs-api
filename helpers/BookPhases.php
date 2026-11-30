<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Each user organises their books in their own groups ("phases", "shelves",
 * "levels"... the word itself is theirs too). Stored as JSON in
 * m_w_user_settings.book_phases:
 *   {"label": "Phase", "phases": [{"key": 1, "name": "Getting unstuck"}, ...]}
 *
 * A book keeps the `key` of its group in m_w_books.phase. Keys are never
 * reused (`next` only ever grows), so deleting or reordering groups can't move
 * a book into another one by accident; a book whose group was deleted is
 * simply "unsorted".
 */
final class BookPhases
{
    public const MAX_PHASES = 30;
    public const MAX_NAME   = 60;
    public const MAX_LABEL  = 30;

    /** The seven phases accounts had before groups became customisable. */
    public static function legacy(): array
    {
        $names = ['Getting unstuck', 'Understanding people', 'Building yourself', 'Understanding systems',
                  'Political theory', 'Advanced strategy', 'Biographies'];
        $out = [];
        foreach ($names as $i => $name) $out[] = ['key' => $i + 1, 'name' => $name];
        return $out;
    }

    /**
     * Validates what the app sends. Returns the normalised value, or an error
     * message (string).
     *
     * @param array{label?:mixed,phases?:mixed} $input
     * @param int $nextFloor the stored `next` key: new groups never get a key below it
     * @return array{label:string,next:int,phases:array<int,array{key:int,name:string}>}|string
     */
    public static function sanitize(array $input, int $nextFloor = 1): array|string
    {
        $label = trim((string)($input['label'] ?? 'Phase'));
        if (self::len($label) > self::MAX_LABEL) return 'label : ' . self::MAX_LABEL . ' caractères maximum.';

        $phases = $input['phases'] ?? null;
        if (!is_array($phases)) return 'phases : une liste est attendue.';
        if (count($phases) > self::MAX_PHASES) return 'phases : ' . self::MAX_PHASES . ' maximum.';

        // Keys the app sent for groups that already exist.
        $used = [];
        foreach ($phases as $p) {
            if (is_array($p) && isset($p['key']) && is_numeric($p['key']) && (int)$p['key'] > 0) $used[(int)$p['key']] = true;
        }
        $next = max($nextFloor, $used ? max(array_keys($used)) + 1 : 1);

        $out = []; $seen = [];
        foreach ($phases as $p) {
            if (!is_array($p)) return 'phases : format invalide.';
            $name = trim((string)($p['name'] ?? ''));
            if ($name === '' || self::len($name) > self::MAX_NAME) {
                return 'phases : chaque nom doit faire de 1 à ' . self::MAX_NAME . ' caractères.';
            }
            $key = (isset($p['key']) && is_numeric($p['key']) && (int)$p['key'] > 0) ? (int)$p['key'] : 0;
            if ($key === 0 || isset($seen[$key])) $key = $next++;   // new group, or duplicated key
            $seen[$key] = true;
            $out[] = ['key' => $key, 'name' => $name];
        }

        return ['label' => $label, 'next' => $next, 'phases' => $out];
    }

    /**
     * What the user has now. Never customised: accounts that already own books
     * keep the seven legacy phases (nothing changes for them); brand new
     * accounts start with no group at all.
     *
     * @return array{label:string,next:int,phases:array<int,array{key:int,name:string}>}
     */
    public static function load(\PDO $db, int $userId): array
    {
        try {
            $stmt = $db->prepare('SELECT book_phases FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $raw = $stmt->fetchColumn();
        } catch (\Throwable) {
            $raw = null; // column not migrated yet
        }

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $clean = self::sanitize($decoded, (int)($decoded['next'] ?? 1));
                if (is_array($clean)) return $clean;
            }
        }

        $stmt = $db->prepare('SELECT 1 FROM m_w_books WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hasBooks = (bool)$stmt->fetchColumn();
        return ['label' => 'Phase', 'next' => $hasBooks ? 8 : 1, 'phases' => $hasBooks ? self::legacy() : []];
    }

    /** False when it couldn't be stored (column missing). */
    public static function save(\PDO $db, int $userId, array $value): bool
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        try {
            $upd = $db->prepare('UPDATE m_w_user_settings SET book_phases = ? WHERE user_id = ?');
            $upd->execute([$json, $userId]);
            if ($upd->rowCount() === 0) {
                $check = $db->prepare('SELECT 1 FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
                $check->execute([$userId]);
                if (!$check->fetchColumn()) {
                    $db->prepare('INSERT INTO m_w_user_settings (user_id, book_phases) VALUES (?, ?)')->execute([$userId, $json]);
                }
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    // mbstring isn't guaranteed on every host.
    private static function len(string $s): int
    {
        return function_exists('mb_strlen') ? mb_strlen($s) : (preg_match_all('/./us', $s) ?: strlen($s));
    }
}
