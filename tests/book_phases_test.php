<?php
require __DIR__ . '/../helpers/BookPhases.php';
use Helpers\BookPhases;
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }

$r = BookPhases::sanitize(['label' => ' Shelf ', 'phases' => [['key' => 1, 'name' => ' Fiction '], ['key' => 2, 'name' => 'Essays']]]);
check('valid input is trimmed and keeps existing keys', is_array($r) && $r['label'] === 'Shelf' && $r['phases'][0] === ['key' => 1, 'name' => 'Fiction'] && $r['phases'][1]['key'] === 2);
check('next key is above every key in use', $r['next'] === 3);

$r = BookPhases::sanitize(['label' => 'Phase', 'phases' => [['key' => 1, 'name' => 'A'], ['name' => 'New one']]]);
check('a group without key gets a new key', $r['phases'][1]['key'] === 2 && $r['next'] === 3);

// The important one: delete the group with the HIGHEST key then add another. Its key must NOT come back.
$r = BookPhases::sanitize(['label' => 'Phase', 'phases' => [['key' => 1, 'name' => 'A'], ['key' => 2, 'name' => 'B'], ['name' => 'Brand new']]], 4);
check('a deleted group\'s key is never reused (next floor from storage)', $r['phases'][2]['key'] === 4 && $r['next'] === 5);

$r = BookPhases::sanitize(['label' => 'Phase', 'phases' => [['key' => 3, 'name' => 'A'], ['key' => 3, 'name' => 'Dup']]]);
check('duplicated keys are repaired', $r['phases'][0]['key'] === 3 && $r['phases'][1]['key'] === 4);

check('empty label is allowed (names only)', BookPhases::sanitize(['label' => '', 'phases' => []])['label'] === '');
check('no groups at all is allowed', BookPhases::sanitize(['phases' => []])['phases'] === []);
check('missing list is rejected', is_string(BookPhases::sanitize(['label' => 'x'])));
check('empty name rejected', is_string(BookPhases::sanitize(['phases' => [['name' => '   ']]])));
check('name too long rejected', is_string(BookPhases::sanitize(['phases' => [['name' => str_repeat('a', 61)]]])));
check('label too long rejected', is_string(BookPhases::sanitize(['label' => str_repeat('a', 31), 'phases' => []])));
check('more than 30 groups rejected', is_string(BookPhases::sanitize(['phases' => array_fill(0, 31, ['name' => 'x'])])));
check('accented names fine', BookPhases::sanitize(['phases' => [['name' => 'Étagère à lire']]])['phases'][0]['name'] === 'Étagère à lire');
check('legacy list has the 7 original phases with keys 1..7', count(BookPhases::legacy()) === 7 && BookPhases::legacy()[6] === ['key' => 7, 'name' => 'Biographies']);
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
