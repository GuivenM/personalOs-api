<?php
declare(strict_types=1);

namespace Helpers;

/** Pure maths behind the monthly recap cards (no database). */
final class RecapStats
{
    /**
     * @param array<int,array{date:string,total:int,done:int}> $days from Stats::days()
     * @return array{done:int,total:int,rate:?float,perfect:int}
     */
    public static function totals(array $days): array
    {
        $done = 0; $total = 0;
        foreach ($days as $d) {
            $done  += min($d['done'], $d['total']);
            $total += $d['total'];
        }
        return [
            'done'    => $done,
            'total'   => $total,
            'rate'    => $total > 0 ? round($done / $total, 3) : null,
            'perfect' => Stats::perfectDays($days),
        ];
    }

    /**
     * Strongest and weakest weekday of the month (0 = Monday). Both are null
     * when there is not enough contrast to say anything (fewer than two
     * weekdays with data, or all equal).
     *
     * @param array<int,?float> $byWeekday
     * @return array{best:?array{dow:int,rate:float},worst:?array{dow:int,rate:float}}
     */
    public static function bestWorst(array $byWeekday): array
    {
        $known = array_filter($byWeekday, fn($r) => $r !== null);
        if (count($known) < 2) return ['best' => null, 'worst' => null];

        $max = max($known); $min = min($known);
        if ($max === $min) return ['best' => null, 'worst' => null];

        return [
            'best'  => ['dow' => (int)array_search($max, $known, true), 'rate' => (float)$max],
            'worst' => ['dow' => (int)array_search($min, $known, true), 'rate' => (float)$min],
        ];
    }
}
