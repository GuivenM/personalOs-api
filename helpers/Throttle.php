<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Tiny file-based rate limiter (no table, no extension needed), used to slow
 * down brute-force logins and mass account creation. Fails open: if the temp
 * directory isn't writable the request is simply not limited.
 */
final class Throttle
{
    /** True when $key already has $max recorded hits within the last $window seconds. */
    public static function blocked(string $key, int $max, int $window): bool
    {
        return count(self::read($key, $window)) >= $max;
    }

    public static function record(string $key, int $window): void
    {
        $hits   = self::read($key, $window);
        $hits[] = time();
        self::write($key, $hits);
    }

    public static function clear(string $key): void
    {
        @unlink(self::path($key));
    }

    public static function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'cli';
    }

    private static function path(string $key): string
    {
        return sys_get_temp_dir() . '/pos_throttle_' . hash('sha256', $key);
    }

    /** @return int[] */
    private static function read(string $key, int $window): array
    {
        $raw = @file_get_contents(self::path($key));
        $all = $raw ? json_decode($raw, true) : [];
        if (!is_array($all)) return [];
        $min = time() - $window;
        return array_values(array_filter($all, fn($t) => is_int($t) && $t > $min));
    }

    /** @param int[] $hits */
    private static function write(string $key, array $hits): void
    {
        @file_put_contents(self::path($key), json_encode($hits), LOCK_EX);
    }
}
