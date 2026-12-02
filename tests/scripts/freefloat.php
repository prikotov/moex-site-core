<?php
/**
 * Тест scripts/ocr_ff.py на fixture GIF состава IMOEX (01.12.2026), офлайн.
 * Проверяет: распознавание 44 FFi и контрольные значения по позиции.
 */
declare(strict_types=1);
require __DIR__ . '/../lib.php';

$fixture = __DIR__ . '/../fixtures/imoex-20261201.gif';
check(is_file($fixture), 'fixture GIF существует');

$py = __DIR__ . '/../../scripts/ocr_ff.py';
$proc = proc_open(['python3', $py, $fixture], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$json = stream_get_contents($pipes[1]);
fclose($pipes[1]); fclose($pipes[2]);
$rc = proc_close($proc);
$r = json_decode((string)$json, true);

check($rc === 0, 'ocr_ff.py код выхода 0');
check(is_array($r) && ($r['ok'] ?? false) === true, 'ok=true');
$ff = $r['ff'] ?? [];
check(count($ff) === 44, 'распознано 44 FFi (получено ' . count($ff) . ')');
$expect = [0 => 0.29 /*AFKS*/, 10 => 0.47 /*GAZP*/, 14 => 0.59 /*LKOH*/, 30 => 0.48 /*SBER*/, 31 => 1.0 /*SBERP*/, 43 => 0.26 /*YDEX*/];
foreach ($expect as $i => $v) {
    check(isset($ff[$i]) && abs($ff[$i] - $v) < 1e-9, "FFi[$i] == $v");
}
check(($r['width'] ?? 0) === 1035, 'ширина 1035');

testFinish('scripts/freefloat (ocr)');