<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Pure statistics for the quit tracker (no database access, easy to test).
 *
 * A "run" is a stretch of time without relapse. The current run started at
 * `quit_at`; every relapse closes the current run and starts a new one.
 */
final class QuitStats
{
    /** Days at which a milestone is celebrated. */
    public const MILESTONES = [1, 3, 7, 14, 30, 60, 90, 180, 365, 730, 1095];

    /**
     * @param \DateTimeImmutable[] $relapseTimes
     * @return array<string,mixed>
     */
    public static function compute(
        \DateTimeImmutable $startedAt,
        \DateTimeImmutable $quitAt,
        array $relapseTimes,
        \DateTimeImmutable $now,
        ?float $dailyCost
    ): array {
        $cleanSeconds = max(0, $now->getTimestamp() - $quitAt->getTimestamp());
        $days         = intdiv($cleanSeconds, 86400);

        // Best run = longest gap between consecutive points
        // [first start, relapse 1, relapse 2, ..., now].
        $points = [$startedAt->getTimestamp()];
        foreach ($relapseTimes as $r) $points[] = $r->getTimestamp();
        sort($points);
        $points[] = $now->getTimestamp();

        $best = $cleanSeconds;
        for ($i = 1; $i < count($points); $i++) {
            $best = max($best, $points[$i] - $points[$i - 1]);
        }

        // Every relapse counts as one lost day; the rest of the time is "saved".
        $sinceStartDays = intdiv(max(0, $now->getTimestamp() - $startedAt->getTimestamp()), 86400);
        $totalCleanDays = max(0, $sinceStartDays - count($relapseTimes));

        $next = null;
        foreach (self::MILESTONES as $m) {
            if ($m > $days) {
                $next = ['days' => $m, 'at' => $quitAt->modify("+$m days")->format('c')];
                break;
            }
        }

        return [
            'clean_seconds'      => $cleanSeconds,
            'clean_days'         => $days,
            'best_days'          => intdiv($best, 86400),
            'relapses'           => count($relapseTimes),
            'total_clean_days'   => $totalCleanDays,
            'money_saved'        => $dailyCost === null ? null : round($totalCleanDays * $dailyCost, 2),
            'next_milestone'     => $next,
            'milestones_reached' => array_values(array_filter(self::MILESTONES, fn($m) => $m <= $days)),
        ];
    }
}
