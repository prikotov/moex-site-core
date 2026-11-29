<?php
/** localhost-фикстуры sitemap и Search.asmx. Реальный moex.com не используется. */
declare(strict_types=1);

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1');

if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nDisallow: /export/xml/\nDisallow: *-csv.aspx*\n";
    return;
}
if ($path === '/bad/sitemap.xml') {
    http_response_code(503);
    echo 'fixture unavailable';
    return;
}
if ($path === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><sitemapindex>';
    foreach (['staticmaterial.xml', 'newsevent.xml.gz', 'sitemap_marketdatainstrument_1.xml', 'sitemap_emidocs.xml', 'broken.xml'] as $name) {
        echo '<sitemap><loc>' . $base . '/' . $name . '</loc></sitemap>';
    }
    echo '</sitemapindex>';
    return;
}
$maps = [
    '/staticmaterial.xml' => ['/a1718', '/ru/markets/?from=1&amp;x=2'],
    '/newsevent.xml.gz' => ['/n105753', '/a1718'],
    '/sitemap_marketdatainstrument_1.xml' => ['/ru/marketdata/instrument/TEST'],
    '/sitemap_emidocs.xml' => ['/ru/emidocs/document/1'],
];
if (isset($maps[$path])) {
    $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset>';
    foreach ($maps[$path] as $loc) {
        $xml .= '<url><loc>' . $base . $loc . '</loc></url>';
    }
    $xml .= '</urlset>';
    if (str_ends_with($path, '.gz')) {
        $body = gzencode($xml);
        header('Content-Type: application/gzip');
        echo $body === false ? '' : $body;
    } else {
        header('Content-Type: application/xml; charset=utf-8');
        echo $xml;
    }
    return;
}
if ($path === '/broken.xml') {
    http_response_code(503);
    echo 'broken submap';
    return;
}
if ($path === '/Search.asmx/SearchAdvanced') {
    $raw = file_get_contents('php://input') ?: '';
    file_put_contents(sys_get_temp_dir() . '/moex_site_core_fixture_last_request.json', $raw);
    $payload = json_decode($raw, true);
    $query = (string)($payload['request'][0]['searchText'] ?? '');
    if ($query === 'http500') {
        http_response_code(500);
        echo 'fixture error';
        return;
    }
    if ($query === 'badjson') {
        header('Content-Type: application/json');
        echo '{not-json';
        return;
    }
    $d = [];
    foreach (($payload['request'] ?? []) as $req) {
        $type = (int)$req['type'];
        $page = (int)$req['pageNum'];
        $results = [];
        if ($query !== 'пустой-запрос') {
            $refs = [1 => '/n105753', 2 => '/n200', 3 => '/a1718', 4 => '/ru/document/1'];
            $ref = $refs[$type];
            if ($page > 0) {
                $ref = preg_replace('~\d+~', (string)(100000 + $page * 10 + $type), $ref, 1) ?: $ref;
            }
            $results[] = [
                'Reference' => $ref,
                'Text' => $type === 3 ? 'Итоги &amp; объёмы' : 'Новость ' . $type,
                'Category' => 'fixture',
                'Date' => '01.11.2025',
            ];
        }
        $d[] = ['Type' => (string)$type, 'TotalPages' => 2, 'CurrentPage' => $page, 'Results' => $results];
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['d' => $d], JSON_UNESCAPED_UNICODE);
    return;
}
http_response_code(404);
echo 'fixture not found: ' . $path;
