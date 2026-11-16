<?php
require __DIR__ . '/../helpers/QuitStats.php';
use Helpers\QuitStats;
date_default_timezone_set('Africa/Porto-Novo');
$now = new DateTimeImmutable('2026-11-12 12:00:00');
function d($s) { return new DateTimeImmutable($s); }
$ok = true;
function check($name, $cond) { global $ok; echo ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"; $ok = $ok && $cond; }

$s = QuitStats::compute(d('2026-11-02 12:00:00'), d('2026-11-02 12:00:00'), [], $now, 6.5);
check('10 days clean, no relapse', $s['clean_days'] === 10 && $s['best_days'] === 10 && $s['relapses'] === 0);
check('money saved = days * cost', $s['money_saved'] === 65.0);
check('milestones reached 1,3,7', $s['milestones_reached'] === [1, 3, 7]);
check('next milestone is 14 days after quit_at', $s['next_milestone']['days'] === 14 && str_starts_with($s['next_milestone']['at'], '2026-11-16T12:00:00'));

$s = QuitStats::compute(d('2026-11-02 12:00:00'), d('2026-11-08 12:00:00'), [d('2026-11-08 12:00:00')], $now, null);
check('relapse restarts the run (4 days)', $s['clean_days'] === 4);
check('best run kept after relapse (6 days)', $s['best_days'] === 6);
check('relapse costs one day: 10 - 1 = 9', $s['total_clean_days'] === 9 && $s['money_saved'] === null);

$s = QuitStats::compute(d('2026-11-12 11:00:00'), d('2026-11-12 11:00:00'), [], $now, null);
check('day 0: under 24h => 0 days, next milestone = 1', $s['clean_days'] === 0 && $s['next_milestone']['days'] === 1 && $s['milestones_reached'] === []);

$s = QuitStats::compute(d('2025-11-12 12:00:00'), d('2025-11-12 12:00:00'), [], $now, null);
check('exactly 1 year => 365 reached, next is 730', $s['clean_days'] === 365 && in_array(365, $s['milestones_reached']) && $s['next_milestone']['days'] === 730);

$s = QuitStats::compute(d('2027-01-01 00:00:00'), d('2027-01-01 00:00:00'), [], $now, null);
check('clock skew (start in the future) never goes negative', $s['clean_seconds'] === 0 && $s['clean_days'] === 0);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
