<?php
/**
 * moex-site-core / query — read-only SQL к SQLite-карте: один SELECT/WITH.
 *
 * php scripts/query.php --sql "SELECT …" [--limit 200] [--db PATH]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/MoexClient.php';

$usage = 'php scripts/query.php --sql "SELECT …" [--limit 200] [--db PATH]';
[$pos, $opt] = MoexClient::argv($argv);
if ($pos !== []) {
    MoexClient::fail('query.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$sql = MoexClient::requireOpt($opt, 'sql', $usage);
$limit = MoexClient::optInt($opt, 'limit', 0, 200, 100000);
$clean = trim((string)preg_replace('~--[^\n]*~', ' ', $sql), " \t\r\n;");
if (preg_match('~^(SELECT|WITH)\b~i', $clean) !== 1) {
    MoexClient::fail('только один оператор SELECT или WITH', ['usage' => $usage]);
}
if (preg_match('~\b(INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|REPLACE|ATTACH|DETACH|PRAGMA|VACUUM|REINDEX)\b~i', $clean) === 1) {
    MoexClient::fail('разрешены только читающие SELECT/WITH', ['usage' => $usage]);
}
if (preg_match('~;\s*\S~', $clean) === 1) {
    MoexClient::fail('один оператор на запрос', ['usage' => $usage]);
}
$dbOpt = MoexClient::optString($opt, 'db');
try {
    $pdo = MoexClient::connectReadonly($dbOpt);
} catch (Throwable $e) {
    MoexClient::fail($e->getMessage());
}
if ($limit > 0 && preg_match('~\bLIMIT\b~i', $clean) !== 1) {
    $sql .= ' LIMIT ' . ($limit + 1);
}
try {
    $st = $pdo->query($sql);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    MoexClient::fail('SQL: ' . $e->getMessage(), ['usage' => $usage]);
}
$truncated = $limit > 0 && count($rows) > $limit;
if ($truncated) {
    array_pop($rows);
}
$columns = array_map('strval', array_keys($rows[0] ?? []));
if ($columns === []) {
    for ($i = 0; $i < $st->columnCount(); $i++) {
        $columns[] = (string)$st->getColumnMeta($i)['name'];
    }
}
MoexClient::emit([
    'ok' => true,
    'db' => realpath($dbOpt ?? MoexClient::DB_DEFAULT),
    'n' => count($rows),
    'columns' => $columns,
    'rows' => $rows,
    'truncated' => $truncated,
    'limit' => $limit,
]);
