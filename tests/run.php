<?php
/** Раннер: scripts/x.php → tests/scripts/x.php, shared/X.php → tests/shared/x.php. */
declare(strict_types=1);
$tests = [
    'docs/skill-md.php', 'docs/md-hygiene.php',
    'shared/moexclient.php', 'shared/freefloatcalc.php',
    'scripts/map.php', 'scripts/search.php', 'scripts/query.php', 'scripts/freefloat.php',
];
$fail = [];
foreach ($tests as $test) {
    $o = [];
    exec('php ' . escapeshellarg(__DIR__ . '/' . $test) . ' 2>&1', $o, $rc);
    echo ($rc === 0 ? 'OK  ' : 'FAIL ') . $test . "\n";
    if ($rc !== 0) {
        $fail[] = $test;
        echo implode("\n", $o), "\n";
    }
}
if ($fail !== []) {
    fwrite(STDERR, 'FAIL: ' . implode(', ', $fail) . "\n");
    exit(1);
}
