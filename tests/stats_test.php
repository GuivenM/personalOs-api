<?php
require __DIR__ . '/../helpers/Stats.php';
use Helpers\Stats;
date_default_timezone_set('Africa/Porto-Novo');
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }
function d($s) { return new DateTimeImmutable($s); }

$today = d('2026-11-18');                       // Wednesday
$from  = d('2026-11-02');                       // Monday, 2 weeks earlier
$expected = [0=>3, 1=>3, 2=>3, 3=>3, 4=>3, 5=>1, 6=>0];   // Mon..Sun
$logs = [
  '2026-11-09' => ['total'=>3,'done'=>3],       // Mon perfect
  '2026-11-10' => ['total'=>3,'done'=>1],       // Tue 1/3
  '2026-11-16' => ['total'=>3,'done'=>3],       // Mon perfect
  '2026-11-17' => ['total'=>3,'done'=>2],       // Tue 2/3
];
$days = Stats::days($logs, $expected, '2026-11-09', $from, $today);
check('days before the first log are left out', $days[0]['date'] === '2026-11-09');
check('a day without logs counts as missed with the template\'s blocks', array_values(array_filter($days, fn($x) => $x['date'] === '2026-11-11'))[0] === ['date'=>'2026-11-11','total'=>3,'done'=>0]);
check('a day with no planned block has total 0 (Sunday)', array_values(array_filter($days, fn($x) => $x['date'] === '2026-11-15'))[0]['total'] === 0);
check('range ends today', end($days)['date'] === '2026-11-18');
check('no logs at all => no days', Stats::days([], $expected, null, $from, $today) === []);

check('perfect days', Stats::perfectDays($days) === 2);
// last 7 days ending yesterday = Nov 11..17: done 0+0+0+0+0+3+2 = 5 of planned 3+3+3+1+0+3+3 = 16
$r7 = Stats::rate($days, 7, $today);
check('rate over 7 days ends yesterday and ignores today', $r7 !== null && abs($r7 - 5/16) < 0.001);
check('rate is null when nothing was planned', Stats::rate([], 7, $today) === null);
$by = Stats::byWeekday($days, $today);
check('weekday averages (Mon 6/6 = 1.0, Tue 3/6 = 0.5)', $by[0] === 1.0 && $by[1] === 0.5);
check('weekday with nothing planned is null (Sunday)', $by[6] === null);
check('longest run of consecutive days', Stats::longestRun(['2026-11-01','2026-11-02','2026-11-03','2026-11-05','2026-11-06']) === 3);
check('longest run ignores duplicates / order', Stats::longestRun(['2026-11-03','2026-11-01','2026-11-02','2026-11-02']) === 3);
check('longest run of nothing is 0', Stats::longestRun([]) === 0);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
