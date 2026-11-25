<?php
/**
 * moex-search: обёртка над поиском сайта Мосбиржи.
 *
 *   php scripts/search.php --query "объем торгов акциями" [--types 1,3,4] [--pages 1] [--page-size 10] [--db PATH]
 *
 * POST /Search.asmx/SearchAdvanced; типы: 1=новости, 2=мероприятия,
 * 3=материалы, 4=документы. Результаты пишутся в карту (sitemap_pages,
 * source='search') и search_results. Точечные запросы; массовое выкачивание
 * поиска не делаем (вежливость, robots).
 * stdout — JSON-отчёт. Код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/MoexClient.php';

[$pos, $opt] = MoexClient::argv($argv);
if (!isset($opt['query']) || trim((string)$opt['query']) === '') {
    fwrite(STDERR, "usage: php scripts/search.php --query \"...\" [--types 1,3,4] [--pages 1] [--page-size 10] [--db PATH]\n");
    exit(1);
}
$query = (string)$opt['query'];
$types = array_map('intval', explode(',', (string)($opt['types'] ?? '1,3,4')));
$pages = max(1, (int)($opt['pages'] ?? 1));
$pageSize = max(1, (int)($opt['page-size'] ?? 10));
$db = isset($opt['db']) ? (string)$opt['db'] : null;

$pdo = MoexClient::connect($db);
$pdo->beginTransaction();
$req = [];
foreach ($types as $t) {
    for ($p = 0; $p < $pages; $p++) {
        $req[] = [
            'searchText' => mb_strtolower($query),
            'searchType' => 'and',
            'searchCategory' => 0,
            'searchCategoryName' => null,
            'dateFrom' => null,
            'dateTo' => null,
            'type' => (string)$t,
            'pageNum' => $p,
            'pageSize' => $pageSize,
        ];
    }
}
$r = MoexClient::postJson(MoexClient::HOST . '/Search.asmx/SearchAdvanced', ['request' => $req, 'langId' => 1]);
MoexClient::log($pdo, MoexClient::HOST . '/Search.asmx/SearchAdvanced', $r['status'], strlen($r['body']), 'search: ' . $query);
if ($r['status'] !== 200) {
    echo json_encode(['ok' => false, 'query' => $query, 'status' => $r['status'], 'note' => substr($r['body'], 0, 200)], JSON_UNESCAPED_UNICODE), "\n";
    exit(1);
}
$data = json_decode($r['body'], true);
$groups = [];
$new = 0;
foreach (($data['d'] ?? []) as $g) {
    $t = $g['Type'] ?? null;
    $results = [];
    foreach (($g['Results'] ?? []) as $i => $res) {
        $url = MoexClient::normUrl((string)$res['Reference']);
        $pdo->prepare('INSERT INTO search_results(ts,query,type,rank,url,title,category,date) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([MoexClient::now(), $query, $t, $i, $url, $res['Text'] ?? null, $res['Category'] ?? null, $res['Date'] ?? null]);
        if (MoexClient::upsertPage($pdo, $url, $res['Text'] ?? null, 'search', 'search', $query)) {
            $new++;
        }
        $results[] = [
            'rank' => $i,
            'url' => $url,
            'title' => $res['Text'] ?? null,
            'category' => $res['Category'] ?? null,
            'date' => $res['Date'] ?? null,
        ];
    }
    $groups[] = ['type' => $t, 'total_pages' => $g['TotalPages'] ?? null, 'results' => $results];
}
$pdo->commit();
echo json_encode([
    'ok' => true,
    'query' => $query,
    'types' => $types,
    'groups' => $groups,
    'new_pages' => $new,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
