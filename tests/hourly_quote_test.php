<?php
require __DIR__ . '/../helpers/HourlyQuote.php';
use Helpers\HourlyQuote;
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }

// Slots: 10-minute windows of the UTC clock.
check('slot changes every 10 minutes', HourlyQuote::slot(0) === 0 && HourlyQuote::slot(599) === 0 && HourlyQuote::slot(600) === 1);
check('slots alternate personal / online', HourlyQuote::isPersonalSlot(1) && !HourlyQuote::isPersonalSlot(2) && HourlyQuote::isPersonalSlot(3));

// Which personal quote: stable inside a slot, inside the list, varies across slots.
check('index is stable for the same user/slot', HourlyQuote::index(7, 1, 500) === HourlyQuote::index(7, 1, 500));
$all = true; for ($s = 0; $s < 144; $s++) { $i = HourlyQuote::index(5, 3, $s); if ($i < 0 || $i >= 5) $all = false; }
check('index always falls inside the list', $all);
$seen = []; for ($s = 0; $s < 144; $s++) $seen[HourlyQuote::index(10, 3, $s)] = 1;
check('index varies across slots', count($seen) > 1);
check('index with no quotes is 0', HourlyQuote::index(0, 1, 9) === 0);

$dir = sys_get_temp_dir() . '/pos_quote_test_' . uniqid();
mkdir($dir);

// Online quote: one fetch per slot, a new one in the next slot.
$calls = 0;
$fetch = function () use (&$calls) { $calls++; return ['text' => "Quote $calls", 'source' => 'Someone']; };
$a = HourlyQuote::online(100, $fetch, $dir, 1000);
$b = HourlyQuote::online(100, $fetch, $dir, 1005);
check('online quote is fetched once per slot', $calls === 1 && $a === $b);
$c = HourlyQuote::online(102, $fetch, $dir, 1200);
check('next slot fetches a new one', $calls === 2 && $c['text'] === 'Quote 2');

// Failed fetch: not retried at once (rate limits), retried after RETRY_AFTER seconds,
// and a success then sticks for the rest of the slot.
$fails = 0;
$bad = function () use (&$fails) { $fails++; return null; };
$x = HourlyQuote::online(110, $bad, $dir, 2000);
$y = HourlyQuote::online(110, $bad, $dir, 2000 + HourlyQuote::RETRY_AFTER - 1);
check('a fresh failure is not retried immediately', $x === null && $y === null && $fails === 1);

$good = function () { return ['text' => 'Online again', 'source' => 'Author']; };
$z = HourlyQuote::online(110, $good, $dir, 2000 + HourlyQuote::RETRY_AFTER);
check('after a few seconds a refresh draws an online quote again', $z !== null && $z['text'] === 'Online again');
$w = HourlyQuote::online(110, $bad, $dir, 2000 + HourlyQuote::RETRY_AFTER + 60);
check('once online succeeded it stays for the slot', $w !== null && $w['text'] === 'Online again');

array_map('unlink', glob($dir . '/*') ?: []); @rmdir($dir);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
