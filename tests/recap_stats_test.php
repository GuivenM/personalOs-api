<?php
require __DIR__ . '/../helpers/Stats.php';
require __DIR__ . '/../helpers/RecapStats.php';
use Helpers\RecapStats;
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }

$days = [
  ['date' => '2026-10-01', 'total' => 3, 'done' => 3],
  ['date' => '2026-10-02', 'total' => 3, 'done' => 1],
  ['date' => '2026-10-03', 'total' => 0, 'done' => 0],
  ['date' => '2026-10-04', 'total' => 2, 'done' => 5],   // more "done" than planned can't inflate the rate
];
$t = RecapStats::totals($days);
check('done counts are capped by what was planned', $t['done'] === 3 + 1 + 0 + 2 && $t['total'] === 8);
check('rate = done / planned', $t['rate'] === 0.75);
check('perfect days', $t['perfect'] === 2);
check('nothing planned => null rate', RecapStats::totals([])['rate'] === null);

$bw = RecapStats::bestWorst([1.0, 0.5, 0.75, null, 0.25, null, null]);
check('best and worst weekday (Mon, Fri)', $bw['best']['dow'] === 0 && $bw['worst']['dow'] === 4 && $bw['worst']['rate'] === 0.25);
check('a single weekday with data says nothing', RecapStats::bestWorst([0.5, null, null, null, null, null, null]) === ['best' => null, 'worst' => null]);
check('all equal says nothing', RecapStats::bestWorst([0.5, 0.5, 0.5, null, null, null, null]) === ['best' => null, 'worst' => null]);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
