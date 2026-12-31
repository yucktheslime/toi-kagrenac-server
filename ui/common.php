<?php
// Shared dashboard setup. Nothing here starts a game turn or changes the database.
require_once __DIR__ . '/../lib/app.php';

// A Trade of Immersion: the dashboard has no login, so it only answers local requests. A request that came
// through a tunnel or proxy (Cloudflare Tunnel, Tailscale Funnel, any reverse proxy) is refused, while the game
// API next to it (turn.php, event.php, ...) stays usable there with its bearer token. Set
// 'dashboard_allow_proxied' => true in config/config.php only if you put your own login in front of it.
$proxied = false;
foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_CF_RAY', 'HTTP_TAILSCALE_FUNNEL_REQUEST', 'HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED', 'HTTP_X_REAL_IP'] as $proxyHeader) {
    if (!empty($_SERVER[$proxyHeader])) { $proxied = true; break; }
}
$uiCfg = [];
if ($proxied) {
    $uiCfgPath = getenv('EXAMPLE_AI_CONFIG') ?: __DIR__ . '/../config/config.php';
    $uiCfg = is_readable($uiCfgPath) ? (include $uiCfgPath) : [];
}
if (!toi_dashboard_allowed((string)($_SERVER['REMOTE_ADDR'] ?? ''), $proxied, is_array($uiCfg) ? $uiCfg : [])) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Dashboard restricted to local access or an explicitly trusted, authenticated reverse proxy.\n";
    exit;
}
unset($uiCfg);


$uiBase = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/ui/index.php'), '/');
if (basename($uiBase) === 'examples') {
    $uiBase = dirname($uiBase);
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
ini_set('display_errors', '0');
session_name('example_ai_dashboard');
session_start(['use_strict_mode' => true, 'cookie_httponly' => true,
    'cookie_samesite' => 'Strict', 'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_path' => $uiBase . '/']);
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}
if (!isset($_SESSION['bulk_review_key']) || !is_string($_SESSION['bulk_review_key'])) {
    $_SESSION['bulk_review_key'] = bin2hex(random_bytes(32));
}
$_SESSION = ['csrf' => $_SESSION['csrf'], 'bulk_review_key' => $_SESSION['bulk_review_key']];
$csrf = $_SESSION['csrf'];

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function check_csrf(): bool
{
    $given = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    return is_string($given) && hash_equals($_SESSION['csrf'], $given);
}

// Unlike API config loading, pages can show a friendly setup message instead of JSON.
function ui_config(): ?array
{
    $path = getenv('EXAMPLE_AI_CONFIG') ?: __DIR__ . '/../config/config.php';
    if (!is_readable($path)) {
        return null;
    }
    // Same forced reload as load_config(): a dashboard save is an atomic same-second replace from
    // another process, which a timestamp check misses (or skips when validate_timestamps=0), so a
    // stale cached copy would show the old provider model.
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }
    try {
        $config = require $path;
        if (is_array($config) && is_string($config['token'] ?? null)
            && strlen($config['token']) >= 16 && !str_contains($config['token'], 'CHANGE_ME')) {
            return $config;
        }
    } catch (Throwable $error) {
        error_log('example-ai dashboard: config could not be loaded');
    }
    return null;
}

// Pages need a nullable connection so a stopped database remains a readable UI state.
function ui_database(array $config): ?\PgSql\Connection
{
    $settings = $config['database'] ?? [];
    $parts = [];
    foreach (['host' => 'localhost', 'port' => 5432, 'name' => 'example_ai_mod', 'user' => 'dwemer', 'password' => ''] as $key => $default) {
        $name = $key === 'name' ? 'dbname' : $key;
        $parts[] = $name . "='" . addcslashes((string)($settings[$key] ?? $default), "'\\") . "'";
    }
    $connection = @pg_connect(implode(' ', $parts) . ' connect_timeout=5', PGSQL_CONNECT_FORCE_NEW);
    return $connection === false ? null : $connection;
}
