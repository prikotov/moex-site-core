<?php
/** Общие помощники офлайн-тестов moex-site-core. Внешний сайт не вызывается. */
declare(strict_types=1);

$GLOBALS['TEST_FAIL'] = 0;
$GLOBALS['TEST_N'] = 0;

function check(bool $cond, string $label): void
{
    $GLOBALS['TEST_N']++;
    if (!$cond) {
        $GLOBALS['TEST_FAIL']++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

/** @return array{rc:int,stdout:string,stderr:string} */
function runProc(string $cmd, array $env = [], ?string $cwd = null): array
{
    $envArr = getenv();
    foreach ($env as $k => $v) {
        $envArr[$k] = $v;
    }
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $envArr);
    if (!is_resource($proc)) {
        throw new RuntimeException('proc_open failed');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['rc' => proc_close($proc), 'stdout' => $stdout, 'stderr' => $stderr];
}

/** @param list<string> $args @param array<string,string> $env */
function runPhp(string $script, array $args = [], array $env = []): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
    foreach ($args as $a) {
        $cmd .= ' ' . escapeshellarg($a);
    }
    return runProc($cmd, $env);
}

/** @return array{proc:resource,url:string} */
function startFixtureServer(): array
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!is_resource($sock)) {
        throw new RuntimeException('нет свободного порта');
    }
    $name = (string)stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr(strrchr($name, ':'), 1);
    $proc = proc_open('php -S 127.0.0.1:' . $port . ' ' . escapeshellarg(__DIR__ . '/fixtures/router.php'), [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('fixture server не запущен');
    }
    fclose($pipes[0]);
    $deadline = microtime(true) + 10;
    do {
        $c = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($c)) {
            fclose($c);
            return ['proc' => $proc, 'url' => 'http://127.0.0.1:' . $port];
        }
        usleep(50000);
    } while (microtime(true) < $deadline);
    proc_terminate($proc);
    proc_close($proc);
    throw new RuntimeException('fixture server не готов');
}

/** @param array{proc:resource}|null $server */
function stopFixtureServer(?array $server): void
{
    if ($server !== null) {
        proc_terminate($server['proc']);
        proc_close($server['proc']);
    }
}

/** @return array<string,string> */
function fixtureEnv(string $url): array
{
    return ['MOEX_SITE_CORE_BASE_URL' => $url, 'MOEX_SITE_CORE_CRAWL_PAUSE_US' => '0'];
}

function testTmp(string $suffix = ''): string
{
    $dir = sys_get_temp_dir() . '/moex_site_core_test_' . getmypid() . $suffix;
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return $dir;
}

function rmrf(string $dir): void
{
    if (is_dir($dir)) {
        exec('rm -rf ' . escapeshellarg($dir));
    }
}

function readJson(string $text): array
{
    $d = json_decode($text, true);
    check(is_array($d), 'stdout — JSON: ' . substr($text, 0, 120));
    return is_array($d) ? $d : [];
}

function testFinish(string $label): never
{
    $fail = $GLOBALS['TEST_FAIL'];
    $n = $GLOBALS['TEST_N'];
    if ($fail > 0) {
        fwrite(STDERR, "{$label}: {$fail} из {$n} тестов упали\n");
        exit(1);
    }
    echo "{$label}: OK, {$n} тестов\n";
    exit(0);
}
