<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Which optional modules a user has switched on.
 *
 * Stored as JSON in m_w_user_settings.modules. NULL means "never chosen":
 * every module is on, so accounts that existed before this feature keep
 * seeing everything. Dashboard and Planning are core and not listed here.
 *
 * This is a display preference: it decides what the app shows, it does not
 * lock the corresponding API routes.
 */
final class Modules
{
    /** Keep in sync with `AppModule` in the Flutter app. */
    public const ALL = ['books', 'journal', 'vision', 'learning', 'music', 'health', 'quit', 'spiritual'];

    /**
     * (The monthly recap is not a module: it is always there.)
     * Keeps only known module ids (deduplicated, canonical order).
     * Returns null when the input isn't a list at all.
     */
    public static function sanitize(mixed $input): ?array
    {
        if (!is_array($input)) return null;
        $wanted = array_map('strval', $input);
        return array_values(array_filter(self::ALL, fn($m) => in_array($m, $wanted, true)));
    }

    /** Enabled module ids, or null = everything (never chosen / column not migrated). */
    public static function load(\PDO $db, int $userId): ?array
    {
        try {
            $stmt = $db->prepare('SELECT modules FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $raw = $stmt->fetchColumn();
        } catch (\Throwable) {
            return null;
        }
        if (!is_string($raw) || $raw === '') return null;
        return self::sanitize(json_decode($raw, true));
    }

    /** Returns false when it couldn't be stored (column missing). */
    public static function save(\PDO $db, int $userId, array $modules): bool
    {
        $json = json_encode(array_values($modules));
        try {
            $upd = $db->prepare('UPDATE m_w_user_settings SET modules = ? WHERE user_id = ?');
            $upd->execute([$json, $userId]);
            if ($upd->rowCount() === 0) {
                $check = $db->prepare('SELECT 1 FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
                $check->execute([$userId]);
                if (!$check->fetchColumn()) {
                    $db->prepare('INSERT INTO m_w_user_settings (user_id, modules) VALUES (?, ?)')->execute([$userId, $json]);
                }
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
