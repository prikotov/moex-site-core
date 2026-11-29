<?php
/**
 * Общий клиент moex-site-core: HTTP, sitemap, SQLite-схема и JSON-контракт.
 * PHP 8.4+, ext-curl, pdo_sqlite, mbstring. Без composer.
 */
declare(strict_types=1);

final class MoexClient
{
    public const UA = 'Mozilla/5.0 (research; moex-site-core)';
    public const HOST = 'https://www.moex.com';
    public const DB_DEFAULT = __DIR__ . '/../data/moex_map.sqlite';
    /** Гигантские подкарты: карточки инструментов и документы эмитентов. */
    public const SKIP_DEFAULT = ['sitemap_marketdatainstrument_', 'sitemap_emidocs'];
    public const CRAWL_PAUSE_US = 700000;

    public const SCHEMA = <<<'SQL'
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

    /** Базовый URL; переопределение нужно только localhost-фикстурам тестов. */
    public static function baseUrl(): string
    {
        $v = getenv('MOEX_SITE_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function crawlPauseUs(): int
    {
        $v = getenv('MOEX_SITE_CORE_CRAWL_PAUSE_US');
        return is_string($v) && preg_match('~^\d+$~', $v) === 1 ? (int)$v : self::CRAWL_PAUSE_US;
    }

    public static function connect(?string $db = null): PDO
    {
        $path = $db ?? self::DB_DEFAULT;
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException('не удалось создать каталог карты: ' . $dir);
        }
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(self::SCHEMA);
        return $pdo;
    }

    /** Соединение только для чтения; файл карты должен существовать. */
    public static function connectReadonly(?string $db = null): PDO
    {
        $path = $db ?? self::DB_DEFAULT;
        if (!is_file($path)) {
            throw new RuntimeException('карта не найдена: ' . $path);
        }
        $pdo = new PDO('sqlite:file:' . $path . '?mode=ro');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    }

    /** GET через curl; gzip распаковывается curl или по магии тела. */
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
        unset($ch);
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

    /** POST JSON через curl (поиск сайта). */
    public static function postJson(string $url, array $payload, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_USERAGENT => self::UA,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        unset($ch);
        if (!is_string($body)) {
            return ['body' => $err, 'status' => 0];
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
        $r = self::fetch(self::baseUrl() . '/robots.txt');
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
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (str_starts_with($href, '//')) {
            return 'https:' . $href;
        }
        if (preg_match('~^https?://~i', $href) === 1) {
            return $href;
        }
        return self::baseUrl() . '/' . ltrim($href, '/');
    }

    public static function pageKind(string $url): string
    {
        $p = parse_url($url, PHP_URL_PATH);
        $p = is_string($p) ? $p : $url;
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

    /** Идемпотентный апсерт страницы: first_seen сохраняется, last_seen обновляется. */
    public static function upsertPage(PDO $pdo, string $url, ?string $title, string $section, string $source, ?string $via): bool
    {
        if ($url === '') {
            throw new InvalidArgumentException('пустой URL страницы');
        }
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

    /** Слить старые URL с `&amp;` в канонические URL с `&`, сохранив заголовок. */
    public static function mergeLegacyEntityUrls(PDO $pdo): int
    {
        $legacy = $pdo->query("SELECT url,title FROM sitemap_pages WHERE instr(url,'&amp;')>0")->fetchAll(PDO::FETCH_ASSOC);
        $find = $pdo->prepare('SELECT url,title FROM sitemap_pages WHERE url=?');
        $title = $pdo->prepare('UPDATE sitemap_pages SET title=? WHERE url=? AND (title IS NULL OR title=?)');
        $delete = $pdo->prepare('DELETE FROM sitemap_pages WHERE url=?');
        $merged = 0;
        foreach ($legacy as $row) {
            $canonical = str_replace('&amp;', '&', (string)$row['url']);
            $find->execute([$canonical]);
            $target = $find->fetch(PDO::FETCH_ASSOC);
            if ($target === false) {
                continue;
            }
            if (($target['title'] ?? '') === '' && ($row['title'] ?? null) !== null) {
                $title->execute([$row['title'], $canonical, '']);
            }
            $delete->execute([$row['url']]);
            $merged++;
        }
        return $merged;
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
                    $next = $argv[$i + 1] ?? '';
                    $opt[$k] = str_starts_with((string)$next, '--') ? '' : $next;
                    if ($opt[$k] !== '') {
                        $i++;
                    }
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }

    public static function optString(array $opt, string $key): ?string
    {
        $v = $opt[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function optInt(array $opt, string $key, int $min, ?int $default = null, ?int $max = null): ?int
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $range = $max === null ? "целое ≥ {$min}" : "целое {$min}…{$max}";
        if (preg_match('~^-?\d+$~', $v) !== 1 || (int)$v < $min || ($max !== null && (int)$v > $max)) {
            self::fail("--{$key}: ожидалось {$range}, получено «{$v}»");
        }
        return (int)$v;
    }

    public static function requireOpt(array $opt, string $key, string $usage): string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            self::fail("нужна опция --{$key}", ['usage' => $usage]);
        }
        return $v;
    }

    /** Печать результата: JSON в stdout, код выхода 0/1. */
    public static function emit(array $json, int $exit = 0): never
    {
        echo json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit($exit);
    }

    /** Отказ: причина в stderr и в JSON (ok=false, error), код выхода 1. */
    public static function fail(string $error, array $extra = [], int $exit = 1): never
    {
        fwrite(STDERR, 'error: ' . $error . "\n");
        self::emit(['ok' => false, 'error' => $error] + $extra, $exit);
    }
}
