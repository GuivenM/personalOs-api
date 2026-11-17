<?php
require __DIR__ . '/../helpers/StarterWeek.php';
require __DIR__ . '/../helpers/UserTimezone.php';
require __DIR__ . '/../helpers/Throttle.php';
require __DIR__ . '/../helpers/Modules.php';
use Helpers\Modules;
use Helpers\StarterWeek; use Helpers\UserTimezone; use Helpers\Throttle;
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }

$blocks = StarterWeek::blocks();
$days = array_unique(array_column($blocks, 0));
check('starter week covers all 7 days', count($days) === 7 && min($days) === 0 && max($days) === 6);
$valid = true; foreach ($blocks as [$d,$n,$desc,$s,$e]) { if ($s >= $e || $n === '') $valid = false; }
check('every starter block has a name and start < end', $valid);
$overlap = false;
foreach ($days as $d) { $day = array_values(array_filter($blocks, fn($b) => $b[0] === $d)); usort($day, fn($a,$b) => strcmp($a[3],$b[3])); for ($i=1;$i<count($day);$i++) if ($day[$i][3] < $day[$i-1][4]) $overlap = true; }
check('no overlapping blocks within a day', !$overlap);

$fr = StarterWeek::blocks('fr'); $en = StarterWeek::blocks('en');
$allFr = true; foreach ($fr as $i => $b) { if ($b[1] === $en[$i][1] || $b[2] === $en[$i][2]) $allFr = false; }
check('starter week fully translated in French (names + descriptions)', $allFr && count($fr) === count($en));
check('starter week: same days and times in both languages', array_map(fn($b) => [$b[0], $b[3], $b[4]], $fr) === array_map(fn($b) => [$b[0], $b[3], $b[4]], $en));
check('valid IANA timezone accepted', UserTimezone::isValid('Europe/Paris') && UserTimezone::isValid('Africa/Porto-Novo') && UserTimezone::isValid('America/New_York'));
check('garbage / injection rejected', !UserTimezone::isValid('Mars/Base') && !UserTimezone::isValid("UTC'; DROP TABLE x;--") && !UserTimezone::isValid(''));

$k = 'test:' . uniqid();
for ($i = 0; $i < 3; $i++) Throttle::record($k, 60);
check('throttle blocks at the limit', Throttle::blocked($k, 3, 60) && !Throttle::blocked($k, 4, 60));
Throttle::clear($k);
check('throttle clear resets', !Throttle::blocked($k, 1, 60));
check('modules: unknown ids dropped, canonical order, deduped', Modules::sanitize(['quit','nope','books','quit']) === ['books','quit']);
check('modules: non-list rejected, empty list allowed', Modules::sanitize('books') === null && Modules::sanitize([]) === []);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
