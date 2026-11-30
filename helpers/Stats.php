<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Pure calculations behind GET /api/schedule/stats (no database access).
 *
 * A day that has no log (the app wasn't opened) still counts as missed:
 * its expected number of blocks comes from the weekly template. Days before
 * the user's first log are left out, so a new account isn't judged on a past
 * it didn't have.
 */
final class Stats
{
    /**
     * @param array<string,array{total:int,done:int}> $logs     per date ('Y-m-d')
     * @param array<int,int>                          $expected blocks planned per weekday (0 = Monday)
     * @return array<int,array{date:string,total:int,done:int}>
     */
    public static function days(
        array $logs,
        array $expected,
        ?string $firstDate,
        \DateTimeImmutable $from,
        \DateTimeImmutable $today
    ): array {
        $out = [];
        if ($firstDate === null) return $out;

        for ($d = $from; $d <= $today; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            if ($key < $firstDate) continue;

            if (isset($logs[$key])) {
                $total = $logs[$key]['total'];
                $done  = $logs[$key]['done'];
            } else {
                $total = $expected[(int)$d->format('N') - 1] ?? 0;
                $done  = 0;
            }
            $out[] = ['date' => $key, 'total' => $total, 'done' => $done];
        }
        return $out;
    }

    /**
     * Completion rate (0..1) over the $lastN days ending YESTERDAY: today is
     * still in progress and would unfairly pull the rate down.
     * Null when there was nothing planned in that window.
     */
    public static function rate(array $days, int $lastN, \DateTimeImmutable $today): ?float
    {
        $end   = $today->modify('-1 day')->format('Y-m-d');
        $start = $today->modify('-' . $lastN . ' days')->format('Y-m-d');
        $done = 0; $total = 0;
        foreach ($days as $d) {
            if ($d['date'] < $start || $d['date'] > $end) continue;
            $done  += min($d['done'], $d['total']);
            $total += $d['total'];
        }
        return $total > 0 ? round($done / $total, 3) : null;
    }

    /** Average completion per weekday (0 = Monday), up to yesterday. Null = no data. */
    public static function byWeekday(array $days, \DateTimeImmutable $today): array
    {
        $end  = $today->modify('-1 day')->format('Y-m-d');
        $done = array_fill(0, 7, 0);
        $tot  = array_fill(0, 7, 0);
        foreach ($days as $d) {
            if ($d['date'] > $end) continue;
            $dow = (int)(new \DateTimeImmutable($d['date']))->format('N') - 1;
            $done[$dow] += min($d['done'], $d['total']);
            $tot[$dow]  += $d['total'];
        }
        $out = [];
        for ($i = 0; $i < 7; $i++) $out[] = $tot[$i] > 0 ? round($done[$i] / $tot[$i], 3) : null;
        return $out;
    }

    /** Days with every planned block done. */
    public static function perfectDays(array $days): int
    {
        return count(array_filter($days, fn($d) => $d['total'] > 0 && $d['done'] >= $d['total']));
    }

    /** Longest run of consecutive calendar days in $dates ('Y-m-d', any order). */
    public static function longestRun(array $dates): int
    {
        $dates = array_values(array_unique($dates));
        sort($dates);
        $best = 0; $run = 0; $prev = null;
        foreach ($dates as $d) {
            $cur = new \DateTimeImmutable($d);
            $run = ($prev !== null && $prev->modify('+1 day')->format('Y-m-d') === $d) ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $cur;
        }
        return $best;
    }
}
