<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Per-user timezone. "Today", streaks, current block... all depend on the
 * user's local day, so on every authenticated request the PHP default
 * timezone AND the MySQL session offset are switched to the user's own.
 * Users without a stored timezone keep the server default (APP_TIMEZONE).
 */
final class UserTimezone
{
    public static function isValid(string $tz): bool
    {
        return in_array($tz, \DateTimeZone::listIdentifiers(), true);
    }

    /** Applies the user's stored timezone, if any. Never throws. */
    public static function apply(\PDO $db, int $userId): void
    {
        try {
            $stmt = $db->prepare('SELECT timezone FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $tz = $stmt->fetchColumn();
        } catch (\Throwable) {
            return; // column not migrated yet
        }

        if (is_string($tz) && $tz !== '' && self::isValid($tz)) self::set($db, $tz);
    }

    public static function set(\PDO $db, string $tz): void
    {
        date_default_timezone_set($tz);
        $offset = (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('P'); // e.g. +01:00
        try {
            $db->exec("SET time_zone = '$offset'");
        } catch (\Throwable) {
        }
    }

    /** Stores the timezone for the user. Returns false when it couldn't (column missing). */
    public static function save(\PDO $db, int $userId, string $tz): bool
    {
        try {
            $upd = $db->prepare('UPDATE m_w_user_settings SET timezone = ? WHERE user_id = ?');
            $upd->execute([$tz, $userId]);
            if ($upd->rowCount() === 0) {
                $check = $db->prepare('SELECT 1 FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
                $check->execute([$userId]);
                if (!$check->fetchColumn()) {
                    $db->prepare('INSERT INTO m_w_user_settings (user_id, timezone) VALUES (?, ?)')->execute([$userId, $tz]);
                }
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
