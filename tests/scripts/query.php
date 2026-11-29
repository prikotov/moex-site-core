<?php
/** Зеркальный тест scripts/query.php: один read-only SELECT/WITH, лимит и ошибки. */
declare(strict_types=1);
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/shared/MoexClient.php';
$root = dirname(__DIR__, 2);
$tmp = testTmp('_query');
$db = $tmp . '/map.sqlite';
$pdo = MoexClient::connect($db);
MoexClient::upsertPage($pdo, 'https://www.moex.com/n1', 'Первая', 'news', 'sitemap', null);
MoexClient::upsertPage($pdo, 'https://www.moex.com/a2', 'Вторая', 'material', 'sitemap', null);
$pdo = null;

$r = runPhp($root . '/scripts/query.php', ['--db', $db, '--sql', 'SELECT url,title FROM sitemap_pages ORDER BY url']);
$d = readJson($r['stdout']);
check($r['rc'] === 0 && ($d['ok'] ?? false) === true && ($d['n'] ?? 0) === 2, 'query: SELECT две строки');
check(($d['columns'] ?? []) === ['url', 'title'] && ($d['truncated'] ?? true) === false, 'query: columns/truncated');
$lim = runPhp($root . '/scripts/query.php', ['--db', $db, '--sql', 'SELECT url FROM sitemap_pages ORDER BY url', '--limit', '1']);
$dl = readJson($lim['stdout']);
check(($dl['n'] ?? 0) === 1 && ($dl['truncated'] ?? false) === true, 'query: limit и truncated');
$cte = runPhp($root . '/scripts/query.php', ['--db', $db, '--sql', 'WITH x AS (SELECT 1 n) SELECT n FROM x']);
$dc = readJson($cte['stdout']);
check($cte['rc'] === 0 && ($dc['rows'][0]['n'] ?? null) === 1, 'query: читающий WITH разрешён');

foreach (['DELETE FROM sitemap_pages', 'WITH x AS (SELECT 1) DELETE FROM sitemap_pages', 'SELECT 1; SELECT 2', 'PRAGMA table_info(sitemap_pages)'] as $i => $sql) {
    $bad = runPhp($root . '/scripts/query.php', ['--db', $db, '--sql', $sql]);
    $bd = readJson($bad['stdout']);
    check($bad['rc'] === 1 && ($bd['ok'] ?? true) === false, 'query: запрет пишущего SQL #' . $i);
}
$missing = runPhp($root . '/scripts/query.php', ['--db', $tmp . '/none.sqlite', '--sql', 'SELECT 1']);
$dm = readJson($missing['stdout']);
check($missing['rc'] === 1 && ($dm['ok'] ?? true) === false && !is_file($tmp . '/none.sqlite'), 'query: отсутствующая карта не создаётся');
$pdo = new PDO('sqlite:' . $db);
check((int)$pdo->query('SELECT COUNT(*) FROM sitemap_pages')->fetchColumn() === 2, 'query: данные не изменены');
$pdo = null;
rmrf($tmp);
testFinish('scripts/query');
