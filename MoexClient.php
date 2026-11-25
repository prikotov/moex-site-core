<?php
/**
 * moex-site-core — общий клиент сайта Мосбиржи (moex.com): SQLite-карта
 * sitemap как кэш и обёртка над поиском сайта (Search.asmx/SearchAdvanced).
 *
 * PHP 8.4+, ext-curl, pdo_sqlite. Без composer.
 * Рыночные данные (свечи, спецификации, итоги торгов) — в соседнем репо
 * moex-core (ISS API); здесь — карта сайта, поиск и материалы/новости.
 */
declare(strict_types=1);

final class MoexClient
{
    public const UA = 'Mozilla/5.0 (research; moex-site-core)';
    public const HOST = 'https://www.moex.com';
    public const DB_DEFAULT = __DIR__ . '/data/moex_map.sqlite';
    /** Гигантские подкарты: карточки инструментов и документы эмитентов. */
    public const SKIP_DEFAULT = ['sitemap_marketdatainstrument_', 'sitemap_emidocs'];
    /** Темп краулинга: пауза между запросами, сек. */
    public const CRAWL_PAUSE_US = 700000;

    public const SCHEMA = <<<SQL
CREATE TABLE IF NOT EXISTS meta(key TEXT PRIMARY KEY, value TEXT);
CREATE TABLE IF NOT EXISTS fetch_log(
  id INTEGER PRIMARY KEY, ts TEXT, url TEXT, status INTEGER, bytes INTEGER, note TEXT);
CREATE TABLE IF NOT EXISTS sitemap_pages(
  url TEXT PRIMARY KEY, title TEXT, section TEXT, page_kind TEXT,
  source TEXT DEFAULT 'sitemap', discovered_via TEXT, first_seen TEXT, last_seen TEXT);
CREATE TABLE IF NOT EXISTS sitemap_files(
  url TEXT PRIMARY KEY, n_urls INTEGER, fetched_at TEXT, skipped TEXT);
CREATE TABLE IF NOT EXISTS search_results(
  id INTEGER PRIMARY KEY, ts TEXT, query TEXT, type INTEGER, rank INTEGER,
  url TEXT, title TEXT, category TEXT, date TEXT);
CREATE TABLE IF NOT EXISTS materials(
  url TEXT PRIMARY KEY, kind TEXT, title TEXT, found_on TEXT, first_seen TEXT, last_seen TEXT);
CREATE INDEX IF NOT EXISTS idx_pages_lower ON sitemap_pages(LOWER(url));
SQL;

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function connect(?string $db = null): PDO
    {
        $path = $db ?? self::DB_DEFAULT;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(self::SCHEMA);
        return $pdo;
    }

    /** GET через curl; gzip распаковывается сам (заголовок или магия тела). */
    public static function fetch(string $url, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => self::UA,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if (!is_string($body)) {
            return ['body' => $err, 'status' => 0];
        }
        if (str_starts_with($body, "\x1f\x8b")) {
            $un = gzdecode($body);
            if ($un !== false) {
                $body = $un;
            }
        }
        return ['body' => $body, 'status' => $status];
    }

    public static function log(PDO $pdo, string $url, int $status, int $bytes, string $note = ''): void
    {
        $pdo->prepare('INSERT INTO fetch_log(ts,url,status,bytes,note) VALUES(?,?,?,?,?)')
            ->execute([self::now(), $url, $status, $bytes, $note]);
    }

    /** Disallow-правила robots.txt для User-agent: *. */
    public static function robotsDisallows(): array
    {
        $r = self::fetch(self::HOST . '/robots.txt');
        $rules = [];
        if ($r['status'] !== 200) {
            return $rules;
        }
        $ua = null;
        foreach (preg_split('/\r\n|\r|\n/', $r['body']) as $line) {
            $line = trim($line);
            if (stripos($line, 'user-agent:') === 0) {
                $ua = trim(substr($line, 11));
            } elseif (stripos($line, 'disallow:') === 0 && $ua === '*') {
                $p = trim(substr($line, 9));
                if ($p !== '') {
                    $rules[] = $p;
                }
            }
        }
        return $rules;
    }

    public static function allowed(string $path, array $rules): bool
    {
        foreach ($rules as $r) {
            if (str_contains($r, '*')) {
                $pat = '~' . str_replace('\*', '.*', preg_quote($r, '~')) . '~';
                if (preg_match($pat, $path)) {
                    return false;
                }
            } elseif (str_starts_with($path, $r)) {
                return false;
            }
        }
        return true;
    }

    public static function normUrl(string $href): string
    {
        return str_starts_with($href, 'http') ? $href : self::HOST . $href;
    }

    public static function pageKind(string $url): string
    {
        $p = str_replace(self::HOST, '', $url);
        if (preg_match('~^/a\d+~', $p)) {
            return 'material';
        }
        if (preg_match('~^/n\d+~', $p)) {
            return 'news';
        }
        if (str_contains($p, '/index/')) {
            return 'index';
        }
        return 'page';
    }

    /** Идемпотентный апсерт страницы: first_seen не трогаем, last_seen обновляем. */
    public static function upsertPage(PDO $pdo, string $url, ?string $title, string $section, string $source, ?string $via): bool
    {
        $st = $pdo->prepare('SELECT url, title FROM sitemap_pages WHERE LOWER(url)=LOWER(?)');
        $st->execute([$url]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $pdo->prepare('INSERT INTO sitemap_pages(url,title,section,page_kind,source,discovered_via,first_seen,last_seen) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([$url, $title, $section, self::pageKind($url), $source, $via, self::now(), self::now()]);
            return true;
        }
        $pdo->prepare("UPDATE sitemap_pages SET title=COALESCE(NULLIF(?,''),title), last_seen=?, discovered_via=COALESCE(discovered_via,?) WHERE url=?")
            ->execute([$title ?? '', self::now(), $via, $row['url']]);
        return false;
    }

    /** POST JSON через curl (поиск сайта). */
    public static function postJson(string $url, array $payload, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_USERAGENT => self::UA,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if (!is_string($body)) {
            return ['body' => $err, 'status' => 0];
        }
        return ['body' => $body, 'status' => $status];
    }

    /** Разбор аргументов: позиционные + --key value + флаги. */
    public static function argv(array $argv, array $flags = []): array
    {
        $opt = [];
        $pos = [];
        $n = count($argv);
        for ($i = 1; $i < $n; $i++) {
            $a = $argv[$i];
            if (str_starts_with($a, '--')) {
                $k = substr($a, 2);
                if (in_array($k, $flags, true)) {
                    $opt[$k] = true;
                } else {
                    $opt[$k] = $argv[$i + 1] ?? '';
                    $i++;
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }
}
