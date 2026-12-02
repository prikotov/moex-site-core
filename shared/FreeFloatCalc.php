<?php
/**
 * FreeFloatCalc — чистый расчёт free-float капитализации.
 * items[] (ticker, ff, доп.поля approveDate/listingLevel/isin/shortName) + cap (тикер=>капитализация)
 * => rows + сводка. Без сети; тестируется офлайн с fixture.
 * ff=null → строка без коэффициента (ff_cap=0, не учитывается в ff_parsed).
 */
declare(strict_types=1);

function ff_compute(array $items, array $cap): array
{
    $rows = []; $totCap = 0.0; $totFF = 0.0; $parsed = 0;
    foreach ($items as $it) {
        $t = $it['ticker']; $f = $it['ff'];
        $c = $cap[$t] ?? 0.0;
        $ffc = $f !== null ? $c * $f : 0.0;
        $row = ['ticker' => $t, 'cap_total' => round($c, 2), 'ff_factor' => $f, 'ff_cap' => round($ffc, 2)];
        foreach (['approveDate', 'listingLevel', 'isin', 'shortName'] as $k) {
            if (isset($it[$k])) { $row[$k] = $it[$k]; }
        }
        $rows[] = $row; $totCap += $c; $totFF += $ffc;
        if ($f !== null) { $parsed++; }
    }
    return ['n' => count($items), 'ff_parsed' => $parsed,
        'cap_total_trln' => round($totCap / 1e12, 4), 'ff_cap_trln' => round($totFF / 1e12, 4),
        'ff_fraction' => $totCap > 0 ? round($totFF / $totCap, 4) : 0.0, 'rows' => $rows];
}