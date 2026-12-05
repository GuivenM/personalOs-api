<?php
declare(strict_types=1);

namespace Helpers;

/**
 * The dashboard quote: ONE quote per hour, the same every time the app asks
 * during that hour. Odd hours show one of the user's own book quotes, even
 * hours an online quote (the other kind is the fallback when one is missing).
 *
 *  - Personal quote: picked from a seed (user + day + hour), no state to store.
 *  - Online quote: fetched once per hour and kept in a small file in the temp
 *    directory (shared by all users in the same hour, which also keeps us far
 *    below the free API's rate limit). A failed fetch is remembered for the
 *    hour too, so the quote never flips halfway through it.
 */
final class HourlyQuote
{
    /** @return array{text: string, source: string}|null */
    public static function get(\PDO $db, int $uid, string $today, int $hour): ?array
    {
        if ($hour % 2 === 1) {
            return self::personal($db, $uid, $today, $hour) ?? self::online($today, $hour);
        }
        return self::online($today, $hour) ?? self::personal($db, $uid, $today, $hour);
    }

    /** Deterministic position of this hour's quote among $count quotes. */
    public static function index(int $count, int $uid, string $today, int $hour): int
    {
        if ($count < 1) return 0;
        return crc32("$uid|$today|$hour") % $count;
    }

    /** @return array{text: string, source: string}|null */
    public static function personal(\PDO $db, int $uid, string $today, int $hour): ?array
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM m_w_book_quotes q
             JOIN m_w_books b ON b.id = q.book_id
             WHERE q.user_id = ?'
        );
        $stmt->execute([$uid]);
        $count = (int)$stmt->fetchColumn();
        if ($count === 0) return null;

        $offset = self::index($count, $uid, $today, $hour); // int: safe to inline
        $stmt = $db->prepare(
            'SELECT q.content AS text, b.title AS source
             FROM m_w_book_quotes q
             JOIN m_w_books b ON b.id = q.book_id
             WHERE q.user_id = ?
             ORDER BY q.id
             LIMIT 1 OFFSET ' . $offset
        );
        $stmt->execute([$uid]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * @param callable|null $fetch  returns ['text' =>, 'source' =>] or null (tests inject one)
     * @return array{text: string, source: string}|null
     */
    public static function online(string $today, int $hour, ?callable $fetch = null, ?string $dir = null): ?array
    {
        $dir  ??= sys_get_temp_dir();
        $file   = $dir . '/pos_quote_' . str_replace('-', '', $today) . sprintf('%02d', $hour);

        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $cached = json_decode($raw, true);
            if (is_array($cached)) {
                $text = (string)($cached['text'] ?? '');
                return $text === '' ? null : ['text' => $text, 'source' => (string)($cached['source'] ?? '')];
            }
        }

        $quote = ($fetch ?? [self::class, 'fetchOnline'])();
        @file_put_contents($file, json_encode($quote ?? ['failed' => true], JSON_UNESCAPED_UNICODE), LOCK_EX);
        self::cleanup($dir, $file);
        return $quote;
    }

    /** @return array{text: string, source: string}|null */
    public static function fetchOnline(): ?array
    {
        $ctx = stream_context_create(['http' => ['timeout' => 3]]);
        $raw = @file_get_contents('https://zenquotes.io/api/random', false, $ctx);
        if (!$raw) return null;

        $data = json_decode($raw, true);
        $text = trim((string)($data[0]['q'] ?? ''));
        $by   = trim((string)($data[0]['a'] ?? ''));
        // When rate-limited, the service answers with a fake "quote" signed zenquotes.io.
        if ($text === '' || strcasecmp($by, 'zenquotes.io') === 0) return null;

        return ['text' => $text, 'source' => $by];
    }

    /** Drops hourly files older than two hours. */
    private static function cleanup(string $dir, string $keep): void
    {
        foreach (glob($dir . '/pos_quote_*') ?: [] as $f) {
            if ($f !== $keep && @filemtime($f) < time() - 7200) @unlink($f);
        }
    }
}
