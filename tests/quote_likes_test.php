<?php
require __DIR__ . '/../helpers/QuoteLikes.php';
use Helpers\QuoteLikes;
$ok = true;
function check($n, $c) { global $ok; echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; $ok = $ok && $c; }

$k = QuoteLikes::key('The only way out is through.');
check('key is a 40-char sha1', strlen($k) === 40 && ctype_xdigit($k));
check('key ignores case and extra spacing', $k === QuoteLikes::key("  the only   way out\n is THROUGH. "));
check('different quotes get different keys', $k !== QuoteLikes::key('Another quote entirely.'));
check('key handles accents (utf-8) case-insensitively', QuoteLikes::key('Être ou ne pas être') === QuoteLikes::key('être OU ne pas ÊTRE'));
echo $ok ? "\nALL PASS\n" : "\nSOME FAILED\n";
