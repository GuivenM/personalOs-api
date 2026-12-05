<?php
require __DIR__ . '/../helpers/HourlyQuote.php';
use Helpers\HourlyQuote;
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }

check('index is stable for the same user/day/hour', HourlyQuote::index(7, 1, '2026-12-05', 14) === HourlyQuote::index(7, 1, '2026-12-05', 14));
$all = true; for ($h = 0; $h < 24; $h++) { $i = HourlyQuote::index(5, 3, '2026-12-05', $h); if ($i < 0 || $i >= 5) $all = false; }
check('index always falls inside the list', $all);
$seen = []; for ($h = 0; $h < 24; $h++) $seen[HourlyQuote::index(10, 3, '2026-12-05', $h)] = 1;
check('index varies across hours', count($seen) > 1);
check('index with no quotes is 0', HourlyQuote::index(0, 1, '2026-12-05', 9) === 0);

$dir = sys_get_temp_dir() . '/pos_quote_test_' . uniqid();
mkdir($dir);
$calls = 0;
$fetch = function () use (&$calls) { $calls++; return ['text' => "Quote $calls", 'source' => 'Someone']; };
$a = HourlyQuote::online('2026-12-05', 10, $fetch, $dir);
$b = HourlyQuote::online('2026-12-05', 10, $fetch, $dir);
check('online quote is fetched once per hour', $calls === 1 && $a === $b);
$c = HourlyQuote::online('2026-12-05', 12, $fetch, $dir);
check('next hour fetches a new one', $calls === 2 && $c['text'] === 'Quote 2');

$fails = 0;
$bad = function () use (&$fails) { $fails++; return null; };
$x = HourlyQuote::online('2026-12-05', 16, $bad, $dir);
$y = HourlyQuote::online('2026-12-05', 16, $bad, $dir);
check('a failed fetch is remembered for the hour (no retry, no flip)', $x === null && $y === null && $fails === 1);

array_map('unlink', glob($dir . '/*') ?: []); @rmdir($dir);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
