<?php
/**
 * Офлайн-тест shared/FreeFloatCalc.php (ff_compute): fixture items + cap, без сети.
 */
declare(strict_types=1);
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../shared/FreeFloatCalc.php';

$items = [
    ['ticker' => 'RASP', 'ff' => 0.07, 'approveDate' => '28.02.2024', 'listingLevel' => 'Второй уровень'],
    ['ticker' => 'MAGN', 'ff' => 0.20],
    ['ticker' => 'ROSN', 'ff' => 0.11],
    ['ticker' => 'MTSS', 'ff' => 0.52],
    ['ticker' => 'NULLT', 'ff' => null],
];
$cap = ['RASP' => 100e9, 'MAGN' => 200e9, 'ROSN' => 300e9, 'MTSS' => 400e9, 'NULLT' => 500e9];
$r = ff_compute($items, $cap);

check($r['n'] === 5, 'n=5');
check($r['ff_parsed'] === 4, 'ff_parsed=4 (null не учтён)');
check(abs($r['cap_total_trln'] - 1.5) < 1e-9, 'cap_total 1.5 трлн');
check(abs($r['ff_cap_trln'] - 0.288) < 1e-9, 'ff_cap 0.288 трлн');
check(abs($r['ff_fraction'] - 0.192) < 1e-9, 'fraction 0.192');
$by = [];
foreach ($r['rows'] as $row) { $by[$row['ticker']] = $row; }
check(abs($by['RASP']['ff_cap'] - 7e9) < 1, 'RASP ff_cap 7 млрд');
check(abs($by['MTSS']['ff_cap'] - 208e9) < 1, 'MTSS ff_cap 208 млрд');
check($by['NULLT']['ff_cap'] === 0.0, 'NULLT ff_cap 0');
check($by['RASP']['approveDate'] === '28.02.2024', 'доп.поле approveDate сохранено');
check(!isset($by['MAGN']['approveDate']), 'доп.поле отсутствует — не добавлено');
// пустой вход
$e = ff_compute([], []);
check($e['n'] === 0 && $e['ff_fraction'] === 0.0, 'пустой вход: fraction 0');

testFinish('shared/freefloatcalc');