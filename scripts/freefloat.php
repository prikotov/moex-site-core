#!/usr/bin/env php
<?php
/**
 * freefloat.php — измеренная капитализация free-float индекса Мосбиржи.
 *
 * Путь: ISS (состав индекса + капитализация TQBR) -> GIF таблицы состава информера MOEX
 * -> OCR колонки Free-float (FFi) через scripts/ocr_ff.py -> sum(капитализация × FFi).
 *
 *   php scripts/freefloat.php --index IMOEX [--date 2026-12-01] [--out FILE.json] [--csv FILE.csv]
 *
 * stdout — JSON {ok, index, date, n, ff_parsed, cap_total_trln, ff_cap_trln, ff_fraction, rows[]};
 * прогресс и предупреждения — stderr. Код выхода 0/1 (2 — неверный ввод).
 * Требуется: php-curl, python3 + Pillow + tesseract (для OCR).
 */

declare(strict_types=1);

$opt = ['index' => null, 'date' => null, 'out' => null, 'csv' => null];
for ($i = 1; $i < $argc; $i++) {
    $a = $argv[$i];
    if (in_array($a, ['--index', '--date', '--out', '--csv'], true)) {
        $opt[substr($a, 2)] = $argv[++$i] ?? null;
    } elseif (str_starts_with($a, '--index=')) { $opt['index'] = substr($a, 8); }
    elseif (str_starts_with($a, '--date=')) { $opt['date'] = substr($a, 7); }
    elseif (str_starts_with($a, '--out=')) { $opt['out'] = substr($a, 6); }
    elseif (str_starts_with($a, '--csv=')) { $opt['csv'] = substr($a, 6); }
}
function out(array $o, int $code): void { fwrite(STDOUT, json_encode($o, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"); exit($code); }
function err(string $s): void { fwrite(STDERR, $s . "\n"); }
if (!$opt['index']) { err('usage: freefloat.php --index IMOEX [--date YYYY-MM-DD] [--out FILE] [--csv FILE]'); out(['ok' => false, 'error' => 'missing --index'], 2); }
$index = strtoupper($opt['index']);

function http_json(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (research; moex-site-core)', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) { throw new RuntimeException("HTTP $code: $url"); }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { throw new RuntimeException("not JSON: $url"); }
    return $j;
}
function http_bin(string $url): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (research; moex-site-core)']);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) { return null; }
    return (string)$body;
}

try {
    // 1) Состав индекса (порядок таблицы) и дата расчёта.
    $an = http_json("https://iss.moex.com/iss/statistics/engines/stock/markets/index/analytics/$index.json?iss.meta=off&limit=300")['analytics'] ?? null;
    if (!$an || empty($an['data'])) { throw new RuntimeException("нет состава индекса $index"); }
    $ci = array_flip($an['columns']);
    $tickers = array_map(fn($r) => $r[$ci['ticker']], $an['data']);
    $date = $opt['date'] ?: ($an['data'][0][$ci['tradedate']] ?? date('Y-m-d'));
    $dcomp = str_replace('-', '', $date);
    err("[$index] состав: " . count($tickers) . " бумаг, дата $date");

    // 2) Капитализация TQBR по тикеру.
    $md = http_json('https://iss.moex.com/iss/engines/stock/markets/shares/boards/TQBR/securities.json?iss.meta=off&iss.only=marketdata&marketdata.columns=SECID,ISSUECAPITALIZATION')['marketdata'];
    $cap = [];
    foreach ($md['data'] as $r) { $cap[$r[0]] = (float)($r[1] ?? 0); }

    // 3) FFi из GIF информера (OCR), с пагинацией.
    $py = __DIR__ . '/ocr_ff.py';
    $ff = [];
    for ($page = 0; $page <= 6; $page++) {
        $bin = http_bin("https://informer.moex.com/ru/index/constituents-$index-$dcomp.gif?page=$page");
        if ($bin === null || !str_starts_with($bin, 'GIF')) { break; }
        $gif = sys_get_temp_dir() . "/ff_{$index}_{$page}.gif";
        file_put_contents($gif, $bin);
        $proc = proc_open(['python3', $py, $gif], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $json = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
        @unlink($gif);
        $r = json_decode((string)$json, true);
        if (!is_array($r) || !($r['ok'] ?? false)) { err("OCR page $page failed: " . ($r['error'] ?? $stderr)); break; }
        $got = count($r['ff']);
        err("  page $page: {$r['width']}x{$r['height']}, FFi +$got");
        if ($got === 0) { break; }
        $ff = array_merge($ff, $r['ff']);
    }
    if (count($ff) !== count($tickers)) {
        err('ВНИМАНИЕ: FFi ' . count($ff) . ' != тикеров ' . count($tickers) . ' — проверить раскладку/пагинацию (см. references/methodology.md)');
    }

    // 4) Расчёт.
    $rows = []; $totCap = 0.0; $totFF = 0.0;
    foreach ($tickers as $i => $t) {
        $f = $ff[$i] ?? null;
        $c = $cap[$t] ?? 0.0;
        $ffc = $f !== null ? $c * $f : 0.0;
        $rows[] = ['ticker' => $t, 'cap_total' => round($c, 2), 'ff_factor' => $f, 'ff_cap' => round($ffc, 2)];
        $totCap += $c; $totFF += $ffc;
    }
    $res = ['ok' => true, 'index' => $index, 'date' => $date, 'n' => count($tickers), 'ff_parsed' => count($ff),
        'cap_total_trln' => round($totCap / 1e12, 4), 'ff_cap_trln' => round($totFF / 1e12, 4),
        'ff_fraction' => $totCap > 0 ? round($totFF / $totCap, 4) : 0.0, 'rows' => $rows];

    if ($opt['csv']) {
        $fh = fopen($opt['csv'], 'w');
        fputcsv($fh, ['index', 'date', 'ticker', 'cap_total_rub', 'ff_factor', 'ff_cap_rub']);
        foreach ($rows as $r) { fputcsv($fh, [$index, $date, $r['ticker'], $r['cap_total'], $r['ff_factor'], $r['ff_cap']]); }
        fclose($fh);
        err('CSV: ' . $opt['csv']);
    }
    if ($opt['out']) { file_put_contents($opt['out'], json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); err('JSON: ' . $opt['out']); }
    out($res, 0);
} catch (Throwable $e) {
    err('ERROR: ' . $e->getMessage());
    out(['ok' => false, 'index' => $index, 'error' => $e->getMessage()], 1);
}