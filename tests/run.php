<?php
/**
 * Офлайн-тесты moex-site-core: чистые функции и схема SQLite; сеть не трогают.
 * Запуск: php tests/run.php. Код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/MoexClient.php';

$fail = 0;
$n = 0;
function check(bool $cond, string $label): void
{
    global $fail, $n;
    $n++;
    if (!$cond) {
        $fail++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

// Классификация URL
check(MoexClient::pageKind('https://www.moex.com/a1718') === 'material', 'kind: /a — material');
check(MoexClient::pageKind('https://www.moex.com/n105753') === 'news', 'kind: /n — news');
check(MoexClient::pageKind('https://www.moex.com/ru/index/MOEX/archive') === 'index', 'kind: /index/ — index');
check(MoexClient::pageKind('https://www.moex.com/ru/markets/') === 'page', 'kind: прочее — page');
check(MoexClient::normUrl('/n105753') === 'https://www.moex.com/n105753', 'norm: относительный');
check(MoexClient::normUrl('https://x.ru/a') === 'https://x.ru/a', 'norm: абсолютный не трогаем');

// robots: префикс и wildcard
$rules = ['/export/xml/', '*-csv.aspx*', '/ru/member/'];
check(!MoexClient::allowed('/export/xml/x.xml', $rules), 'robots: префикс запрещён');
check(!MoexClient::allowed('/ru/issue-csv.aspx?id=1', $rules), 'robots: wildcard запрещён');
check(MoexClient::allowed('/n105753', $rules), 'robots: разрешённый путь');

// argv: флаги и значения
[$pos, $opt] = MoexClient::argv(['x', '--query', 'объем торгов', '--include-all', '--pages', '2'], ['include-all']);
check($opt['query'] === 'объем торгов', 'argv: значение');
check($opt['include-all'] === true, 'argv: флаг');
check($opt['pages'] === '2', 'argv: число строкой');
check($pos === [], 'argv: позиционных нет');

// Схема и апсерты на временной базе
$tmp = sys_get_temp_dir() . '/moex_test_' . getmypid() . '.sqlite';
$pdo = MoexClient::connect($tmp);
check($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name='idx_pages_lower'")->fetchColumn() == 1, 'schema: индекс LOWER(url)');
check(MoexClient::upsertPage($pdo, 'https://www.moex.com/n1', 'Заголовок', 'newsevent', 'sitemap', 'baselinks') === true, 'upsert: новая страница');
check(MoexClient::upsertPage($pdo, 'https://www.moex.com/n1', '', 'newsevent', 'sitemap', null) === false, 'upsert: повтор не новая');
$row = $pdo->query("SELECT title, first_seen, last_seen FROM sitemap_pages WHERE url='https://www.moex.com/n1'")->fetch(PDO::FETCH_ASSOC);
check($row['title'] === 'Заголовок', 'upsert: пустой title не затирает');
check(MoexClient::upsertPage($pdo, 'https://www.moex.com/n1', 'Новый', 'search', 'search', 'q') === false, 'upsert: title обновляется');
$row = $pdo->query("SELECT title, discovered_via FROM sitemap_pages WHERE url='https://www.moex.com/n1'")->fetch(PDO::FETCH_ASSOC);
check($row['title'] === 'Новый', 'upsert: новый title применён');
check($row['discovered_via'] === 'baselinks', 'upsert: discovered_via не перезаписывается');
$pdo = null;
unlink($tmp);

if ($fail > 0) {
    fwrite(STDERR, "{$fail} из {$n} тестов упали\n");
    exit(1);
}
echo "OK: {$n} тестов\n";
