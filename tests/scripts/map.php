<?php
/** Зеркальный тест scripts/map.php: sitemap-индекс, gzip, skip, HTTP-ошибка, идемпотентность. */
declare(strict_types=1);
require_once __DIR__ . '/../lib.php';
$root = dirname(__DIR__, 2);
$tmp = testTmp('_map');
$db = $tmp . '/map.sqlite';
$server = startFixtureServer();
try {
    $env = fixtureEnv($server['url']);
    $r = runPhp($root . '/scripts/map.php', ['--db', $db], $env);
    check($r['rc'] === 0, 'map: код 0 — ' . $r['stderr']);
    $d = readJson($r['stdout']);
    check(($d['ok'] ?? false) === true, 'map: ok');
    check(($d['locs_imported'] ?? 0) === 4, 'map: 4 loc из двух подкарт');
    check(($d['pages_total'] ?? 0) === 3, 'map: дубликат /a1718 склеен, 3 URL');
    check(($d['kinds'] ?? []) == ['material' => 1, 'news' => 1, 'page' => 1], 'map: kinds');
    check(count($d['sitemap_files'] ?? []) === 5, 'map: все пять подкарт в отчёте');
    $skipped = array_values(array_filter($d['sitemap_files'] ?? [], fn($f) => $f['skipped'] !== null));
    check(count($skipped) === 3, 'map: две giant-подкарты и HTTP 503 отмечены');

    $r2 = runPhp($root . '/scripts/map.php', ['--db', $db], $env);
    $d2 = readJson($r2['stdout']);
    check($r2['rc'] === 0 && ($d2['pages_total'] ?? 0) === 3, 'map: повтор идемпотентен');
    $pdo = new PDO('sqlite:' . $db);
    check((int)$pdo->query('SELECT COUNT(*) FROM sitemap_pages')->fetchColumn() === 3, 'map: SQLite 3 страницы');
    check((int)$pdo->query("SELECT COUNT(*) FROM sitemap_pages WHERE url LIKE '%?from=1&x=2'")->fetchColumn() === 1, 'map: XML entity декодирована');
    check((int)$pdo->query('SELECT COUNT(*) FROM sitemap_files')->fetchColumn() === 5, 'map: статусы пяти файлов сохранены');
    $pdo = null;

    $all = runPhp($root . '/scripts/map.php', ['--include-all', '--db', $db], $env);
    $da = readJson($all['stdout']);
    check($all['rc'] === 0 && ($da['pages_total'] ?? 0) === 5, 'map: --include-all добавляет две giant-подкарты');
    check(($da['locs_imported'] ?? 0) === 6, 'map: include-all импортирует 6 loc');
    $left = array_values(array_filter($da['sitemap_files'] ?? [], fn($f) => $f['skipped'] !== null));
    check(count($left) === 1 && str_contains((string)$left[0]['skipped'], '503'), 'map: include-all оставляет только broken');

    $bad = runPhp($root . '/scripts/map.php', ['--db', $tmp . '/bad.sqlite'], fixtureEnv($server['url'] . '/bad'));
    $badJson = readJson($bad['stdout']);
    check($bad['rc'] === 1 && ($badJson['ok'] ?? true) === false && ($badJson['status'] ?? 0) === 503, 'map: ошибка корня — код 1 и JSON');
} finally {
    stopFixtureServer($server);
    rmrf($tmp);
}
testFinish('scripts/map');
