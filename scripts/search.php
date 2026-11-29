<?php
/**
 * moex-site-core / search — живой поиск сайта Мосбиржи Search.asmx.
 *
 * php scripts/search.php --query "…" [--types 1,3,4] [--pages 1] [--page-size 10] [--db PATH]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexClient.php';

$usage = 'php scripts/search.php --query "…" [--types 1,3,4] [--pages 1] [--page-size 10] [--db PATH]';
[$pos, $opt] = MoexClient::argv($argv);
if ($pos !== []) {
    MoexClient::fail('search.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$query = trim(MoexClient::requireOpt($opt, 'query', $usage));
$rawTypes = (string)($opt['types'] ?? '1,3,4');
$types = [];
foreach (explode(',', $rawTypes) as $part) {
    $part = trim($part);
    if (preg_match('~^[1-4]$~', $part) !== 1 || in_array((int)$part, $types, true)) {
        MoexClient::fail('--types: уникальные значения 1,2,3,4 через запятую', ['usage' => $usage]);
    }
    $types[] = (int)$part;
}
$pages = MoexClient::optInt($opt, 'pages', 1, 1, 100);
$pageSize = MoexClient::optInt($opt, 'page-size', 1, 10, 100);
$db = MoexClient::optString($opt, 'db');
$pdo = null;
try {
    $req = [];
    foreach ($types as $type) {
        for ($page = 0; $page < $pages; $page++) {
            $req[] = [
                'searchText' => mb_strtolower($query),
                'searchType' => 'and',
                'searchCategory' => 0,
                'searchCategoryName' => null,
                'dateFrom' => null,
                'dateTo' => null,
                'type' => (string)$type,
                'pageNum' => $page,
                'pageSize' => $pageSize,
            ];
        }
    }
    $endpoint = MoexClient::baseUrl() . '/Search.asmx/SearchAdvanced';
    $r = MoexClient::postJson($endpoint, ['request' => $req, 'langId' => 1]);
    $pdo = MoexClient::connect($db);
    MoexClient::log($pdo, $endpoint, $r['status'], strlen($r['body']), 'search: ' . $query);
    if ($r['status'] !== 200) {
        MoexClient::fail('поиск: HTTP ' . $r['status'], ['query' => $query, 'status' => $r['status']]);
    }
    $data = json_decode($r['body'], true);
    if (!is_array($data) || !isset($data['d']) || !is_array($data['d'])) {
        MoexClient::fail('поиск: HTTP 200, но ответ не содержит корректный JSON с массивом d', ['query' => $query, 'status' => 200]);
    }

    $groups = [];
    $new = 0;
    $pdo->beginTransaction();
    foreach ($data['d'] as $g) {
        if (!is_array($g)) {
            throw new RuntimeException('поиск: элемент d не является объектом');
        }
        $type = isset($g['Type']) ? (int)$g['Type'] : null;
        $results = [];
        foreach (($g['Results'] ?? []) as $i => $res) {
            if (!is_array($res) || !isset($res['Reference'])) {
                throw new RuntimeException('поиск: результат без Reference');
            }
            $url = MoexClient::normUrl((string)$res['Reference']);
            $title = isset($res['Text']) ? html_entity_decode((string)$res['Text'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
            $category = $res['Category'] ?? null;
            $date = $res['Date'] ?? null;
            $pdo->prepare('INSERT INTO search_results(ts,query,type,rank,url,title,category,date) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([MoexClient::now(), $query, $type, $i, $url, $title, $category, $date]);
            if (MoexClient::upsertPage($pdo, $url, $title, 'search', 'search', $query)) {
                $new++;
            }
            $results[] = ['rank' => $i, 'url' => $url, 'title' => $title, 'category' => $category, 'date' => $date];
        }
        $groups[] = [
            'type' => $type,
            'current_page' => isset($g['CurrentPage']) ? (int)$g['CurrentPage'] : null,
            'total_pages' => isset($g['TotalPages']) ? (int)$g['TotalPages'] : null,
            'results' => $results,
        ];
    }
    $pdo->commit();
    MoexClient::emit(['ok' => true, 'query' => $query, 'types' => $types, 'groups' => $groups, 'new_pages' => $new]);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    MoexClient::fail('search.php: ' . $e->getMessage(), ['query' => $query, 'usage' => $usage]);
}
