<?php
declare(strict_types=1);

namespace Helpers;

/**
 * The dashboard quote: ONE quote per 10-minute slot, the same every time the
 * app asks during that slot. Slots alternate: personal (one of the user's own
 * book quotes) on odd slots, online on even slots. Slots come from the UTC
 * clock, so the online quote is the same for every user at the same moment.
 *
 *  - Personal quote: picked from a seed (user + slot), no state to store.
 *  - Online quote: fetched once per slot and kept in a small file in the temp
 *    directory (shared by all users, which also keeps us far below the free
 *    APIs' rate limits). Two providers are tried before giving up.
 *
 * A personal quote can also show up in an online slot, as a fallback when the
 * online fetch failed. That failure is only remembered for a few seconds, so
 * refreshing the app tries to draw an online quote again instead of staying
 * stuck on the fallback for the whole slot.
 */
final class HourlyQuote
{
    public const SLOT_SECONDS = 600;

    /** Seconds before a failed online fetch is tried again. */
    public const RETRY_AFTER = 10;

    /** Slot number (10-minute window) of a Unix time; defaults to now. */
    public static function slot(?int $now = null): int
    {
        return intdiv($now ?? time(), self::SLOT_SECONDS);
    }

    /** Odd slots show a personal quote, even slots an online one. */
    public static function isPersonalSlot(int $slot): bool
    {
        return $slot % 2 === 1;
    }

    /** @return array{text: string, source: string}|null */
    public static function get(\PDO $db, int $uid, ?int $now = null): ?array
    {
        $slot = self::slot($now);
        if (self::isPersonalSlot($slot)) {
            return self::personal($db, $uid, $slot) ?? self::online($slot, null, null, $now);
        }
        // Online slot: the personal quote is only a fallback when no online one is available.
        return self::online($slot, null, null, $now) ?? self::personal($db, $uid, $slot);
    }

    /** Deterministic position of this slot's quote among $count quotes. */
    public static function index(int $count, int $uid, int $slot): int
    {
        if ($count < 1) return 0;
        return crc32("$uid|$slot") % $count;
    }

    /**
     * One of the user's own quotes: their book quotes first, then the ones they typed in.
     * @return array{text: string, source: string}|null
     */
    public static function personal(\PDO $db, int $uid, int $slot): ?array
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM m_w_book_quotes q
             JOIN m_w_books b ON b.id = q.book_id
             WHERE q.user_id = ?'
        );
        $stmt->execute([$uid]);
        $books = (int)$stmt->fetchColumn();

        try {
            $own = CustomQuotes::count($db, $uid);
        } catch (\PDOException) {
            $own = 0; // m_w_custom_quotes not migrated yet
        }

        $total = $books + $own;
        if ($total === 0) return null;

        $offset = self::index($total, $uid, $slot); // int: safe to inline
        if ($offset >= $books) {
            return CustomQuotes::at($db, $uid, $offset - $books);
        }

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
     * @param int|null      $now    Unix time (tests inject one); defaults to now
     * @return array{text: string, source: string}|null
     */
    public static function online(int $slot, ?callable $fetch = null, ?string $dir = null, ?int $now = null): ?array
    {
        $dir ??= sys_get_temp_dir();
        $now ??= time();
        $file  = $dir . '/pos_quote_' . $slot;

        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $cached = json_decode($raw, true);
            if (is_array($cached)) {
                if (!empty($cached['failed'])) {
                    // A recent failure is not retried right away (rate limits), an older one is.
                    if ($now - (int)($cached['at'] ?? 0) < self::RETRY_AFTER) return null;
                } else {
                    $text = (string)($cached['text'] ?? '');
                    if ($text !== '') return ['text' => $text, 'source' => (string)($cached['source'] ?? '')];
                }
            }
        }

        $quote = ($fetch ?? [self::class, 'fetchOnline'])();
        @file_put_contents(
            $file,
            json_encode($quote ?? ['failed' => true, 'at' => $now], JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        self::cleanup($dir, $file);
        return $quote;
    }

    /** Tries each online provider in turn. @return array{text: string, source: string}|null */
    public static function fetchOnline(): ?array
    {
        return self::fromZenQuotes() ?? self::fromDummyJson();
    }

    /** @return array{text: string, source: string}|null */
    private static function fromZenQuotes(): ?array
    {
        $data = self::getJson('https://zenquotes.io/api/random');
        $text = trim((string)($data[0]['q'] ?? ''));
        $by   = trim((string)($data[0]['a'] ?? ''));
        // When rate-limited, the service answers with a fake "quote" signed zenquotes.io.
        if ($text === '' || strcasecmp($by, 'zenquotes.io') === 0) return null;

        return ['text' => $text, 'source' => $by];
    }

    /** @return array{text: string, source: string}|null */
    private static function fromDummyJson(): ?array
    {
        $data = self::getJson('https://dummyjson.com/quotes/random');
        $text = trim((string)($data['quote'] ?? ''));
        if ($text === '') return null;

        return ['text' => $text, 'source' => trim((string)($data['author'] ?? ''))];
    }

    private static function getJson(string $url): ?array
    {
        $ctx = stream_context_create(['http' => ['timeout' => 2]]);
        $raw = @file_get_contents($url, false, $ctx);
        if (!$raw) return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** Drops slot files older than two hours. */
    private static function cleanup(string $dir, string $keep): void
    {
        foreach (glob($dir . '/pos_quote_*') ?: [] as $f) {
            if ($f !== $keep && @filemtime($f) < time() - 7200) @unlink($f);
        }
    }
}
