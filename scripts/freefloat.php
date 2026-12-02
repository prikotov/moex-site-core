#!/usr/bin/env php
<?php
/**
 * freefloat.php — измеренная капитализация free-float бумаг Мосбиржи, два источника.
 *
 *   --source api    листинговый free-float: JSON-API MOEX site-free-floats (98 бумаг,
 *                   листинговое раскрытие, без OCR). Рыночный срез.
 *   --source index  текущий индексный FFi: GIF таблицы состава информера MOEX -> OCR
 *                   (scripts/ocr_ff.py) для --index. Единая методика расчёта индекса.
 *   --source both   оба источника + сравнение по бумагам (листинговый vs текущий).
 *
 *   php scripts/freefloat.php --source api
 *   php scripts/freefloat.php --source index --index IMOEX [--date YYYY-MM-DD]
 *   php scripts/freefloat.php --source both --index MOEXBMI [--out FILE] [--csv FILE]
 *
 * Капитализация — из ISS TQBR (ISSUECAPITALIZATION); free-float = sum(cap × FF).
 * stdout — JSON; прогресс и предупреждения — stderr. Код выхода 0/1 (2 — неверный ввод).
 * Требуется: php-curl; для index/both — python3 + Pillow + tesseract (OCR).
 * Методика и различие источников — references/freefloat.md.
 */

declare(strict_types=1);

require_once __DIR__ . '/../shared/FreeFloatCalc.php';

$opt = ['source' => null, 'index' => null, 'date' => null, 'out' => null, 'csv' => null];
for ($i = 1; $i < $argc; $i++) {
    $a = $argv[$i];
    if (in_array($a, ['--source', '--index', '--date', '--out', '--csv'], true)) {
        $opt[substr($a, 2)] = $argv[++$i] ?? null;
    } elseif (str_starts_with($a, '--source=')) { $opt['source'] = substr($a, 9); }
    elseif (str_starts_with($a, '--index=')) { $opt['index'] = substr($a, 8); }
    elseif (str_starts_with($a, '--date=')) { $opt['date'] = substr($a, 7); }
    elseif (str_starts_with($a, '--out=')) { $opt['out'] = substr($a, 6); }
    elseif (str_starts_with($a, '--csv=')) { $opt['csv'] = substr($a, 6); }
}
function out(array $o, int $code): void { fwrite(STDOUT, json_encode($o, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"); exit($code); }
function err(string $s): void { fwrite(STDERR, $s . "\n"); }

$source = $opt['source'] ?: ($opt['index'] ? 'index' : 'api');
if (!in_array($source, ['api', 'index', 'both'], true)) { err('usage: --source api|index|both'); out(['ok' => false, 'error' => 'bad --source'], 2); }
if (in_array($source, ['index', 'both'], true) && !$opt['index']) { err('--source index/both требует --index'); out(['ok' => false, 'error' => 'missing --index'], 2); }
$index = $opt['index'] ? strtoupper($opt['index']) : null;

function http_json(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (research; moex-site-core)', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false || $code !== 200) { throw new RuntimeException("HTTP $code: $url"); }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { throw new RuntimeException("not JSON: $url"); }
    return $j;
}
function http_bin(string $url): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (research; moex-site-core)']);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($body === false || $code !== 200) ? null : (string)$body;
}

/** Капитализация TQBR по тикеру. */
function fetchCap(): array {
    $md = http_json('https://iss.moex.com/iss/engines/stock/markets/shares/boards/TQBR/securities.json?iss.meta=off&iss.only=marketdata&marketdata.columns=SECID,ISSUECAPITALIZATION')['marketdata'];
    $cap = [];
    foreach ($md['data'] as $r) { $cap[$r[0]] = (float)($r[1] ?? 0); }
    return $cap;
}

/** Листинговый free-float из JSON-API MOEX (без OCR). */
function runApi(array $cap): array {
    $url = 'https://web.moex.com/moex-web-icdb-api/api/v1/site-free-floats?pageNumber=0&pageSize=500&order=&dir=asc&query=';
    $d = http_json($url);
    $items = [];
    foreach ($d['list'] ?? [] as $r) {
        $items[] = ['ticker' => $r['tradeCode'], 'ff' => isset($r['freeFloat']) ? (float)$r['freeFloat'] : null,
            'approveDate' => $r['approveDate'] ?? null, 'listingLevel' => $r['listingLevel'] ?? null,
            'isin' => $r['isin'] ?? null, 'shortName' => $r['shortName'] ?? null];
    }
    err('[api] листинговый free-float: ' . count($items) . ' бумаг (site-free-floats)');
    $res = ff_compute($items, $cap);
    $res['source'] = 'api';
    $res['total_in_api'] = $d['page']['totalElements'] ?? count($items);
    return $res;
}

/** Текущий индексный FFi из GIF информера (OCR). */
function runIndex(string $index, ?string $dateOpt, array $cap): array {
    $an = http_json("https://iss.moex.com/iss/statistics/engines/stock/markets/index/analytics/$index.json?iss.meta=off&limit=300")['analytics'] ?? null;
    if (!$an || empty($an['data'])) { throw new RuntimeException("нет состава индекса $index"); }
    $ci = array_flip($an['columns']);
    $tickers = array_map(fn($r) => $r[$ci['ticker']], $an['data']);
    $date = $dateOpt ?: ($an['data'][0][$ci['tradedate']] ?? date('Y-m-d'));
    $dcomp = str_replace('-', '', $date);
    err("[$index] состав: " . count($tickers) . " бумаг, дата $date");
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
    if (count($ff) !== count($tickers)) { err('ВНИМАНИЕ: FFi ' . count($ff) . ' != тикеров ' . count($tickers) . ' — проверить раскладку/пагинацию (references/freefloat.md)'); }
    $items = [];
    foreach ($tickers as $i => $t) { $items[] = ['ticker' => $t, 'ff' => $ff[$i] ?? null]; }
    $res = ff_compute($items, $cap);
    $res['source'] = 'index'; $res['index'] = $index; $res['date'] = $date;
    return $res;
}

try {
    $cap = fetchCap();
    if ($source === 'api') {
        $res = runApi($cap);
    } elseif ($source === 'index') {
        $res = runIndex($index, $opt['date'], $cap);
    } else { // both
        $api = runApi($cap);
        $idx = runIndex($index, $opt['date'], $cap);
        $apiFF = []; foreach ($api['rows'] as $r) { $apiFF[$r['ticker']] = $r['ff_factor']; }
        $compare = [];
        foreach ($idx['rows'] as $r) {
            $t = $r['ticker'];
            if (isset($apiFF[$t]) && $apiFF[$t] !== null && $r['ff_factor'] !== null) {
                $compare[] = ['ticker' => $t, 'ff_listing' => $apiFF[$t], 'ff_index' => $r['ff_factor'],
                    'diff' => round($apiFF[$t] - $r['ff_factor'], 4)];
            }
        }
        $res = ['source' => 'both', 'index' => $index, 'date' => $idx['date'],
            'api' => $api, 'index_result' => $idx, 'compare' => $compare, 'compare_n' => count($compare)];
        err('[both] сравнение листинговый vs текущий: ' . count($compare) . ' общих бумаг');
    }
    $res = ['ok' => true] + $res;

    if ($opt['csv']) {
        $rows = $source === 'both' ? $res['index_result']['rows'] : $res['rows'];
        $fh = fopen($opt['csv'], 'w');
        fputcsv($fh, ['source', 'ticker', 'cap_total_rub', 'ff_factor', 'ff_cap_rub', 'approveDate', 'listingLevel']);
        foreach ($rows as $r) { fputcsv($fh, [$source, $r['ticker'], $r['cap_total'], $r['ff_factor'], $r['ff_cap'], $r['approveDate'] ?? '', $r['listingLevel'] ?? '']); }
        fclose($fh);
        err('CSV: ' . $opt['csv']);
    }
    if ($opt['out']) { file_put_contents($opt['out'], json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); err('JSON: ' . $opt['out']); }
    out($res, 0);
} catch (Throwable $e) {
    err('ERROR: ' . $e->getMessage());
    out(['ok' => false, 'source' => $source, 'error' => $e->getMessage()], 1);
}