<?php
/**
 * moex-map: импорт sitemap сайта Мосбиржи в SQLite-карту.
 *
 *   php scripts/map.php [--include-all] [--db PATH]
 *
 * sitemap.xml — индекс из 15 подкарт. По умолчанию пропускаются гигантские
 * sitemap_marketdatainstrument_* (карточки инструментов) и sitemap_emidocs
 * (документы эмитентов); --include-all включает их.
 * stdout — JSON-отчёт, прогресс — в stderr. Код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/MoexClient.php';

[$pos, $opt] = MoexClient::argv($argv, ['include-all']);
$db = isset($opt['db']) ? (string)$opt['db'] : null;

$pdo = MoexClient::connect($db);
$pdo->beginTransaction();
$r = MoexClient::fetch(MoexClient::HOST . '/sitemap.xml');
for ($try = 0; $try < 2 && $r['status'] !== 200; $try++) {
    sleep(2);
    $r = MoexClient::fetch(MoexClient::HOST . '/sitemap.xml');
}
MoexClient::log($pdo, MoexClient::HOST . '/sitemap.xml', $r['status'], strlen($r['body']));
if ($r['status'] !== 200) {
    fwrite(STDERR, "sitemap.xml: {$r['status']}\n");
    echo json_encode(['ok' => false, 'status' => $r['status']], JSON_UNESCAPED_UNICODE), "\n";
    exit(1);
}
preg_match_all('~<loc>([^<]+)</loc>~', $r['body'], $m);
$files = [];
$total = 0;
foreach ($m[1] as $url) {
    $name = basename($url);
    $skip = null;
    if (!isset($opt['include-all'])) {
        foreach (MoexClient::SKIP_DEFAULT as $s) {
            if (str_starts_with($name, $s)) {
                $skip = $s;
                break;
            }
        }
    }
    if ($skip !== null) {
        $pdo->prepare('INSERT OR REPLACE INTO sitemap_files VALUES(?,?,?,?)')
            ->execute([$url, null, MoexClient::now(), 'skip: ' . $skip]);
        $files[] = ['url' => $url, 'name' => $name, 'n_urls' => null, 'skipped' => 'skip: ' . $skip];
        fwrite(STDERR, "skip {$name}\n");
        continue;
    }
    usleep(MoexClient::CRAWL_PAUSE_US);
    $sr = MoexClient::fetch($url);
    MoexClient::log($pdo, $url, $sr['status'], strlen($sr['body']), 'sitemap');
    if ($sr['status'] !== 200) {
        $pdo->prepare('INSERT OR REPLACE INTO sitemap_files VALUES(?,?,?,?)')
            ->execute([$url, null, MoexClient::now(), 'http ' . $sr['status']]);
        $files[] = ['url' => $url, 'name' => $name, 'n_urls' => null, 'skipped' => 'http ' . $sr['status']];
        fwrite(STDERR, "{$name} http {$sr['status']}\n");
        continue;
    }
    preg_match_all('~<loc>([^<]+)</loc>~', $sr['body'], $lm);
    $locs = $lm[1];
    foreach ($locs as $loc) {
        MoexClient::upsertPage($pdo, MoexClient::normUrl($loc), null, $name, 'sitemap', null);
    }
    $pdo->prepare('INSERT OR REPLACE INTO sitemap_files VALUES(?,?,?,?)')
        ->execute([$url, count($locs), MoexClient::now(), null]);
    $total += count($locs);
    $files[] = ['url' => $url, 'name' => $name, 'n_urls' => count($locs), 'skipped' => null];
    fwrite(STDERR, "{$name} " . count($locs) . "\n");
}
$pdo->prepare('INSERT OR REPLACE INTO meta VALUES(?,?)')->execute(['last_update', MoexClient::now()]);
$pdo->commit();
$kinds = [];
foreach ($pdo->query('SELECT page_kind, COUNT(*) c FROM sitemap_pages GROUP BY page_kind') as $row) {
    $kinds[$row['page_kind']] = (int)$row['c'];
}
$pagesTotal = (int)$pdo->query('SELECT COUNT(*) FROM sitemap_pages')->fetchColumn();
echo json_encode([
    'ok' => true,
    'sitemap_files' => $files,
    'locs_imported' => $total,
    'pages_total' => $pagesTotal,
    'kinds' => $kinds,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
