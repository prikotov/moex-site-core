<?php
/**
 * moex-site-core / map — импорт sitemap-индекса сайта Мосбиржи в SQLite.
 *
 * php scripts/map.php [--include-all] [--db PATH]
 * stdout — JSON, прогресс — stderr, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexClient.php';

[$pos, $opt] = MoexClient::argv($argv, ['include-all']);
if ($pos !== []) {
    MoexClient::fail('map.php не принимает позиционные аргументы');
}
$db = MoexClient::optString($opt, 'db');
$pdo = null;
try {
    $pdo = MoexClient::connect($db);
    $rootUrl = MoexClient::baseUrl() . '/sitemap.xml';
    $r = ['status' => 0, 'body' => ''];
    for ($try = 0; $try < 3; $try++) {
        if ($try > 0) {
            sleep(2);
        }
        $r = MoexClient::fetch($rootUrl);
        MoexClient::log($pdo, $rootUrl, $r['status'], strlen($r['body']));
        if ($r['status'] === 200) {
            break;
        }
    }
    if ($r['status'] !== 200) {
        MoexClient::fail('sitemap.xml: HTTP ' . $r['status'], ['status' => $r['status']]);
    }
    preg_match_all('~<loc>([^<]+)</loc>~i', $r['body'], $m);
    if (($m[1] ?? []) === []) {
        MoexClient::fail('sitemap.xml: не найдено ни одного loc');
    }

    $pdo->beginTransaction();
    $files = [];
    $total = 0;
    foreach ($m[1] as $href) {
        $url = MoexClient::normUrl($href);
        $path = parse_url($url, PHP_URL_PATH);
        $name = basename(is_string($path) ? $path : $url);
        $skip = null;
        if (!isset($opt['include-all'])) {
            foreach (MoexClient::SKIP_DEFAULT as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $skip = $prefix;
                    break;
                }
            }
        }
        if ($skip !== null) {
            $pdo->prepare('INSERT OR REPLACE INTO sitemap_files(url,n_urls,fetched_at,skipped) VALUES(?,?,?,?)')
                ->execute([$url, null, MoexClient::now(), 'skip: ' . $skip]);
            $files[] = ['url' => $url, 'name' => $name, 'n_urls' => null, 'skipped' => 'skip: ' . $skip];
            fwrite(STDERR, "skip {$name}\n");
            continue;
        }

        usleep(MoexClient::crawlPauseUs());
        $sr = MoexClient::fetch($url);
        MoexClient::log($pdo, $url, $sr['status'], strlen($sr['body']), 'sitemap');
        if ($sr['status'] !== 200) {
            $pdo->prepare('INSERT OR REPLACE INTO sitemap_files(url,n_urls,fetched_at,skipped) VALUES(?,?,?,?)')
                ->execute([$url, null, MoexClient::now(), 'http ' . $sr['status']]);
            $files[] = ['url' => $url, 'name' => $name, 'n_urls' => null, 'skipped' => 'http ' . $sr['status']];
            fwrite(STDERR, "{$name} http {$sr['status']}\n");
            continue;
        }
        preg_match_all('~<loc>([^<]+)</loc>~i', $sr['body'], $lm);
        $locs = $lm[1] ?? [];
        foreach ($locs as $loc) {
            MoexClient::upsertPage($pdo, MoexClient::normUrl($loc), null, $name, 'sitemap', null);
        }
        $pdo->prepare('INSERT OR REPLACE INTO sitemap_files(url,n_urls,fetched_at,skipped) VALUES(?,?,?,?)')
            ->execute([$url, count($locs), MoexClient::now(), null]);
        $total += count($locs);
        $files[] = ['url' => $url, 'name' => $name, 'n_urls' => count($locs), 'skipped' => null];
        fwrite(STDERR, "{$name} " . count($locs) . "\n");
    }
    $merged = MoexClient::mergeLegacyEntityUrls($pdo);
    if ($merged > 0) {
        fwrite(STDERR, "legacy entity URLs merged: {$merged}\n");
    }
    $pdo->prepare('INSERT OR REPLACE INTO meta(key,value) VALUES(?,?)')->execute(['last_update', MoexClient::now()]);
    $pdo->commit();

    $kinds = [];
    foreach ($pdo->query('SELECT page_kind, COUNT(*) c FROM sitemap_pages GROUP BY page_kind') as $row) {
        $kinds[$row['page_kind']] = (int)$row['c'];
    }
    MoexClient::emit([
        'ok' => true,
        'sitemap_files' => $files,
        'locs_imported' => $total,
        'pages_total' => (int)$pdo->query('SELECT COUNT(*) FROM sitemap_pages')->fetchColumn(),
        'kinds' => $kinds,
    ]);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    MoexClient::fail('map.php: ' . $e->getMessage());
}
