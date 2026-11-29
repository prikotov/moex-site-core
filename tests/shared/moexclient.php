<?php
/** Зеркальный тест shared/MoexClient.php: чистые функции, схема, read-only. */
declare(strict_types=1);
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/shared/MoexClient.php';

check(MoexClient::pageKind('https://www.moex.com/a1718') === 'material', 'kind: /a — material');
check(MoexClient::pageKind('https://www.moex.com/n105753') === 'news', 'kind: /n — news');
check(MoexClient::pageKind('https://www.moex.com/ru/index/MOEX/archive') === 'index', 'kind: /index/ — index');
check(MoexClient::pageKind('http://fixture/ru/markets/') === 'page', 'kind: прочее — page');
check(MoexClient::normUrl('/n105753') === 'https://www.moex.com/n105753', 'norm: относительный');
check(MoexClient::normUrl('https://example.com/a') === 'https://example.com/a', 'norm: абсолютный не меняется');
check(MoexClient::normUrl('//www.moex.com/n1') === 'https://www.moex.com/n1', 'norm: protocol-relative');
check(MoexClient::normUrl('/a1?x=1&amp;y=2') === 'https://www.moex.com/a1?x=1&y=2', 'norm: XML entity');

$rules = ['/export/xml/', '*-csv.aspx*', '/ru/member/'];
check(!MoexClient::allowed('/export/xml/x.xml', $rules), 'robots: префикс');
check(!MoexClient::allowed('/ru/issue-csv.aspx?id=1', $rules), 'robots: wildcard');
check(MoexClient::allowed('/n105753', $rules), 'robots: разрешённый путь');

[$pos, $opt] = MoexClient::argv(['x', '--query', 'объем торгов', '--include-all', '--pages', '2'], ['include-all']);
check($opt['query'] === 'объем торгов', 'argv: значение');
check($opt['include-all'] === true, 'argv: флаг');
check($opt['pages'] === '2', 'argv: число строкой');
check($pos === [], 'argv: позиционных нет');
[, $missing] = MoexClient::argv(['x', '--query', '--pages', '2']);
check($missing['query'] === '' && $missing['pages'] === '2', 'argv: значение не поглощает следующий флаг');

$tmp = testTmp('_shared');
$db = $tmp . '/map.sqlite';
$pdo = MoexClient::connect($db);
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name='idx_pages_lower'")->fetchColumn() === 1, 'schema: индекс LOWER(url)');
check(MoexClient::upsertPage($pdo, 'https://www.moex.com/n1', 'Заголовок', 'newsevent', 'sitemap', 'baselinks'), 'upsert: новая');
check(!MoexClient::upsertPage($pdo, 'https://www.moex.com/N1', '', 'newsevent', 'sitemap', null), 'upsert: case-insensitive повтор');
$row = $pdo->query("SELECT title, first_seen, last_seen FROM sitemap_pages WHERE url='https://www.moex.com/n1'")->fetch(PDO::FETCH_ASSOC);
check($row['title'] === 'Заголовок', 'upsert: пустой title не затирает');
check(!MoexClient::upsertPage($pdo, 'https://www.moex.com/n1', 'Новый', 'search', 'search', 'q'), 'upsert: title обновляется');
$row = $pdo->query("SELECT title, discovered_via FROM sitemap_pages WHERE url='https://www.moex.com/n1'")->fetch(PDO::FETCH_ASSOC);
check($row['title'] === 'Новый' && $row['discovered_via'] === 'baselinks', 'upsert: title новый, первый discovered_via сохранён');
$pdo = null;
$ro = MoexClient::connectReadonly($db);
check($ro->query('SELECT COUNT(*) FROM sitemap_pages')->fetchColumn() == 1, 'readonly: чтение');
$readOnlyRejected = false;
try {
    $ro->exec("INSERT INTO meta(key,value) VALUES('x','y')");
} catch (PDOException) {
    $readOnlyRejected = true;
}
check($readOnlyRejected, 'readonly: запись запрещена');
$ro = null;
$pdo = MoexClient::connect($db);
MoexClient::upsertPage($pdo, 'https://www.moex.com/a2?x=1&amp;y=2', 'Старый заголовок', 'sitemap', 'sitemap', null);
MoexClient::upsertPage($pdo, 'https://www.moex.com/a2?x=1&y=2', null, 'sitemap', 'sitemap', null);
check(MoexClient::mergeLegacyEntityUrls($pdo) === 1, 'legacy: сущность &amp; слита с каноническим URL');
$legacy = $pdo->query("SELECT title FROM sitemap_pages WHERE url='https://www.moex.com/a2?x=1&y=2'")->fetchColumn();
check($legacy === 'Старый заголовок', 'legacy: заголовок сохранён');
check((int)$pdo->query("SELECT COUNT(*) FROM sitemap_pages WHERE url LIKE '%&amp;%'")->fetchColumn() === 0, 'legacy: дубликат удалён');
$pdo = null;
rmrf($tmp);
testFinish('shared/moexclient');
