<?php
declare(strict_types=1);

// Only this file belongs in the API web root.
ini_set('display_errors', '0');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; object-src 'none'");

function respond(int $code, array $body = []): never
{
    http_response_code($code);
    if ($code !== 204) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
    exit;
}

function reject(int $code, string $message): never
{
    respond($code, ['error' => $message]);
}

set_exception_handler(static function (Throwable $error): void {
    // Avoid leaking server paths, credentials, SQL or ride information.
    error_log('Ride server: ' . get_class($error) . ' (' . $error->getCode() . ')');
    if (!headers_sent()) reject(500, 'Server error. Check the private configuration and error log.');
    exit;
});

if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['HTTPS'] ?? '') !== '1') {
    reject(403, 'HTTPS required');
}
// Override this path on hosts that keep private files elsewhere.
$private = getenv('VELO_PRIVATE') ?: dirname($_SERVER['DOCUMENT_ROOT']) . '/velo-private';
if (!is_file($private . '/config.php')) reject(503, 'Private configuration missing');
$config = require $private . '/config.php';
header('Vary: Origin');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$read = $method === 'GET';
if ($origin !== '') {
    if (!str_starts_with($origin, 'https://') || !in_array($origin, $config['origins'], true)) {
        reject(403, 'Origin denied');
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Ghost-Session, X-Ride-Key, X-Delete-Key');
    header('Access-Control-Max-Age: 600');
} elseif (!$read) {
    reject(403, 'Origin required');
}
$uri = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$path = explode('/index.php/', $uri, 2)[1] ?? '';
if (!preg_match('~^(login|callback|logout|health|ghosts|races|ghosts/[a-f0-9]{24})$~D', $path)) reject(404, 'Unknown endpoint');
if ($method === 'OPTIONS') respond(204);

if (array_key_exists('oidc', $config)) {
    require $private . '/oidc.php';
    authenticateGhost($config, $path, $method);
} else {
    // Same-origin GET may omit Origin. Authenticate all data requests independently of CORS.
    $hash = $config['key_hash'] ?? '';
    if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) reject(503, 'Set a ride key');
    $key = $_SERVER['HTTP_X_RIDE_KEY'] ?? '';
    if ($key === '' || !hash_equals($hash, hash('sha256', $key))) reject(401, 'Invalid ride key');
}
require $private . '/api.php';
