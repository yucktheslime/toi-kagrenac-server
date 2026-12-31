<?php
// Dashboard-owned image route: existing local/trusted-authenticated-proxy guard.
// No public API read route, external image URL, filesystem path or image decoder.
require __DIR__ . '/common.php';
require_once __DIR__ . '/../lib/npc_portraits.php';

function portrait_unavailable(): never
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Portrait unavailable.\n";
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    exit;
}
$id = $_GET['npc_id'] ?? null;
if (!npc_portrait_id($id)) {
    portrait_unavailable();
}
session_write_close();
$config = ui_config();
$db = $config !== null ? ui_database($config) : null;
if ($db === null || schema_problem($db) !== null) {
    portrait_unavailable();
}
$result = @pg_query_params($db, 'SELECT rgb_hex, rgba_hex FROM ex_npc_portraits WHERE npc_id = $1', [$id]);
if ($result === false || pg_num_rows($result) !== 1) {
    portrait_unavailable();
}
$rgb = pg_fetch_result($result, 0, 0);
$rgba = pg_fetch_result($result, 0, 1);
$png = is_string($rgba) ? npc_portrait_png_geometry($rgba) : (is_string($rgb) ? npc_portrait_png($rgb) : null);
if ($png === null) {
    portrait_unavailable();
}
header('Content-Type: image/png');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . strlen($png));
echo $png;
