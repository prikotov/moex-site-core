<?php
/** Зеркальный тест scripts/search.php: POST, страницы, пустой результат, валидация и JSON-ошибки. */
declare(strict_types=1);
require_once __DIR__ . '/../lib.php';
$root = dirname(__DIR__, 2);
$tmp = testTmp('_search');
$db = $tmp . '/map.sqlite';
$server = startFixtureServer();
try {
    $env = fixtureEnv($server['url']);
    $args = ['--query', 'Объем Торгов', '--types', '1,3', '--pages', '2', '--page-size', '2', '--db', $db];
    $r = runPhp($root . '/scripts/search.php', $args, $env);
    check($r['rc'] === 0, 'search: код 0 — ' . $r['stderr']);
    $d = readJson($r['stdout']);
    check(($d['ok'] ?? false) === true && ($d['query'] ?? '') === 'Объем Торгов', 'search: ok и исходный query');
    check(($d['types'] ?? []) === [1, 3], 'search: типы');
    check(count($d['groups'] ?? []) === 4, 'search: 2 типа × 2 страницы = 4 группы');
    check(($d['new_pages'] ?? 0) === 4, 'search: четыре новых URL');
    check(($d['groups'][0]['current_page'] ?? null) === 0 && ($d['groups'][1]['current_page'] ?? null) === 1, 'search: CurrentPage');
    $titles = array_column($d['groups'][2]['results'] ?? [], 'title');
    check(($titles[0] ?? '') === 'Итоги & объёмы', 'search: HTML entity в заголовке декодирована');

    $payload = json_decode((string)file_get_contents(sys_get_temp_dir() . '/moex_site_core_fixture_last_request.json'), true);
    check(count($payload['request'] ?? []) === 4 && ($payload['langId'] ?? 0) === 1, 'search: тело POST');
    check(($payload['request'][0]['searchText'] ?? '') === 'объем торгов', 'search: lowercase searchText');
    check(($payload['request'][0]['pageSize'] ?? 0) === 2 && ($payload['request'][1]['pageNum'] ?? -1) === 1, 'search: pageSize/pageNum');

    $again = runPhp($root . '/scripts/search.php', $args, $env);
    $da = readJson($again['stdout']);
    check($again['rc'] === 0 && ($da['new_pages'] ?? -1) === 0, 'search: повтор не создаёт страницы');
    $pdo = new PDO('sqlite:' . $db);
    check((int)$pdo->query('SELECT COUNT(*) FROM search_results')->fetchColumn() === 8, 'search: история обеих выдач');
    check((int)$pdo->query('SELECT COUNT(*) FROM sitemap_pages')->fetchColumn() === 4, 'search: четыре страницы в SQLite');
    $pdo = null;

    $empty = runPhp($root . '/scripts/search.php', ['--query', 'пустой-запрос', '--db', $db], $env);
    $de = readJson($empty['stdout']);
    check($empty['rc'] === 0 && count($de['groups'] ?? []) === 3, 'search: пустая выдача — валидный ответ');
    check(array_sum(array_map(fn($g) => count($g['results']), $de['groups'] ?? [])) === 0, 'search: ноль результатов, не ошибка');

    foreach ([
        ['--query', 'x', '--types', '0'],
        ['--query', 'x', '--types', '1,1'],
        ['--query', 'x', '--pages', '0'],
        ['--query', 'x', '--page-size', '101'],
        ['--pages', '1'],
    ] as $i => $badArgs) {
        $bad = runPhp($root . '/scripts/search.php', $badArgs, $env);
        $bd = readJson($bad['stdout']);
        check($bad['rc'] === 1 && ($bd['ok'] ?? true) === false && isset($bd['error']), 'search: отказ невалидного ввода #' . $i);
    }

    $http = runPhp($root . '/scripts/search.php', ['--query', 'http500', '--db', $db], $env);
    $dh = readJson($http['stdout']);
    check($http['rc'] === 1 && ($dh['status'] ?? 0) === 500, 'search: HTTP 500 — код 1');
    $json = runPhp($root . '/scripts/search.php', ['--query', 'badjson', '--db', $db], $env);
    $dj = readJson($json['stdout']);
    check($json['rc'] === 1 && ($dj['ok'] ?? true) === false && ($dj['status'] ?? 0) === 200, 'search: HTTP 200 + bad JSON не принимается за успех');
} finally {
    stopFixtureServer($server);
    rmrf($tmp);
}
testFinish('scripts/search');
