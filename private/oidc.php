<?php
declare(strict_types=1);

const ISSUER = 'https://auth.bainer.ca';
const OIDC = ISSUER . '/module.php/oidc/';

function challenge(string $verifier): string
{
    return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
}

// Only call the fixed issuer over verified TLS. Never follow redirects with credentials.
function provider(string $endpoint, array $options): array
{
    $curl = curl_init(OIDC . $endpoint);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
    ] + $options);
    $body = curl_exec($curl);
    if (!$body || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) reject(401, 'Sign-in failed');
    return json_decode($body, true, 32, JSON_THROW_ON_ERROR);
}

function loginFlow(array $config, string $path): never
{
    $client = $config['oidc'];
    foreach (['client_id', 'redirect_uri'] as $field) {
        if (empty($client[$field])) reject(503, 'Configure Bainer Auth');
    }
    if (!empty($client['client_secret'])) reject(503, 'Public client required. Remove the old client secret.');
    if (!str_starts_with($client['redirect_uri'], 'https://')) reject(503, 'HTTPS callback required');
    session_name('__Host-VeloLogin');
    session_start(['use_strict_mode' => 1, 'use_only_cookies' => 1, 'cookie_path' => '/',
        'cookie_secure' => true, 'cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
    if ($path === 'login') {
        $target = $_GET['game'] ?? '';
        if (!in_array($target, $config['origins'], true) || !str_starts_with($target, 'https://')) {
            reject(403, 'Unknown game');
        }
        session_regenerate_id(true);
        $_SESSION = [
            'target' => $target, 'state' => bin2hex(random_bytes(32)),
            'verifier' => bin2hex(random_bytes(32)), 'expires' => time() + 300,
        ];
        $params = [
            'client_id' => $client['client_id'], 'redirect_uri' => $client['redirect_uri'],
            'response_type' => 'code', 'scope' => 'openid', 'state' => $_SESSION['state'],
            'code_challenge_method' => 'S256', 'code_challenge' => challenge($_SESSION['verifier']),
        ];
        session_write_close();
        header('Location: ' . OIDC . 'authorization?' . http_build_query($params));
        exit;
    }

    $flow = $_SESSION;
    if (($flow['expires'] ?? 0) <= time() || !is_string($_GET['state'] ?? null)
        || !hash_equals($flow['state'], $_GET['state'])) reject(400, 'Invalid or expired login');
    $_SESSION = [];
    session_destroy();
    if (!in_array($flow['target'], $config['origins'], true)) reject(403, 'Unknown game');
    if (!is_string($_GET['code'] ?? null) || empty($_GET['code'])) reject(400, 'Login cancelled');

    // Public client: allowlist the request fields even when upgrading an old config.
    $tokens = provider('token', [CURLOPT_POSTFIELDS => http_build_query([
        'grant_type' => 'authorization_code', 'code' => $_GET['code'],
        'redirect_uri' => $client['redirect_uri'], 'client_id' => $client['client_id'],
        'code_verifier' => $flow['verifier'],
    ])]);
    // Resolve the subject via UserInfo with the access token from this exchange only.
    // Never accept a client-supplied ID token, access token or subject.
    $access = $tokens['access_token'] ?? '';
    if (!is_string($access) || !preg_match('~^[a-zA-Z0-9._+/-]+=*$~D', $access)) reject(401, 'Missing access token');
    $user = provider('userinfo', [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $access]]);
    if (!is_string($user['sub'] ?? null) || $user['sub'] === '') reject(401, 'Missing subject');

    $db = require __DIR__ . '/db.php';
    $token = bin2hex(random_bytes(32));
    $db->exec('DELETE FROM rq_sessions WHERE expires <= UNIX_TIMESTAMP()');
    $db->prepare('INSERT INTO rq_sessions (token_hash,rider_hash,expires) VALUES (?,?,UNIX_TIMESTAMP()+14400)')
       ->execute([hash('sha256', $token), hash('sha256', ISSUER . "\0" . $user['sub'])]);
    $nonce = bin2hex(random_bytes(16));
    header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; frame-ancestors 'none'; base-uri 'none'");
    header('Content-Type: text/html; charset=utf-8');
    $target = json_encode($flow['target'], JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    echo "<!doctype html><meta charset=utf-8><title>Vélo 514</title>Retournez au jeu / Return to the game.
        <script nonce='$nonce'>history.replaceState(null,'',location.pathname);
        if(window.opener){window.opener.postMessage({type:'velo-login',token:'$token'},$target);window.close()}</script>";
    exit;
}

function authenticateGhost(array $config, string $path, string $method): void
{
    global $db;
    if ($method === 'GET' && in_array($path, ['login', 'callback'], true)) loginFlow($config, $path);
    $token = $_SERVER['HTTP_X_GHOST_SESSION'] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) reject(401, 'Sign in required');
    $db = require __DIR__ . '/db.php';
    $hash = hash('sha256', $token);
    if ($method === 'POST' && $path === 'logout') {
        $db->prepare('DELETE FROM rq_sessions WHERE token_hash=?')->execute([$hash]);
        respond(204);
    }
    $stmt = $db->prepare('SELECT 1 FROM rq_sessions WHERE token_hash=? AND expires>UNIX_TIMESTAMP()');
    $stmt->execute([$hash]);
    if (!$stmt->fetchColumn()) reject(401, 'Sign in required');
    $stmt->closeCursor();
}
