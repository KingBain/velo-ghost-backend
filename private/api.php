<?php
declare(strict_types=1);

require __DIR__ . '/records.php';


function body(int $max = 65536): object
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') reject(415, 'JSON required');
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) reject(413, 'Body too large');
    $raw = file_get_contents('php://input', false, null, 0, $max + 1);
    if (strlen($raw) > $max) reject(413, 'Body too large');
    $record = json_decode($raw, false, 32);
    if (!is_object($record)) reject(400, 'Expected a JSON object');
    return $record;
}

$db ??= require __DIR__ . '/db.php';

if ($read && $path === 'health') {
    $db->query('SELECT 1 FROM rq_ghosts LIMIT 0')->closeCursor();
    respond(200, ['ok' => true, 'races' => true]);
}
if ($read && ($path === 'ghosts' || $path === 'races')) {
    respond(200, ['ghosts' => findGhosts($db, $path === 'races')]);
}
if ($method === 'POST' && $path === 'ghosts') {
    $g = checkedGhost(body(512 * 1024));
    $id = bin2hex(random_bytes(12));
    $key = bin2hex(random_bytes(32));
    $db->prepare('INSERT INTO rq_ghosts (id,key_hash,created,net,course,side,laps,seconds,payload)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
        $id, hash('sha256', $key), time(), $g['net'], $g['course'], $g['side'],
        $g['race']['laps'] ?? null, $g['race']['time'] ?? null,
        json_encode($g, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ]);
    respond(201, compact('id', 'key'));
}
if ($method === 'DELETE' && str_starts_with($path, 'ghosts/')) {
    $id = substr($path, 7);
    $key = $_SERVER['HTTP_X_DELETE_KEY'] ?? '';
    $stmt = $db->prepare('DELETE FROM rq_ghosts WHERE id=? AND key_hash=?');
    $stmt->execute([$id, hash('sha256', $key)]);
    if ($stmt->rowCount()) respond(204);
    $exists = $db->prepare('SELECT 1 FROM rq_ghosts WHERE id=?');
    $exists->execute([$id]);
    if ($exists->fetchColumn()) reject(403, 'Invalid deletion key');
    reject(404, 'Unknown ghost');
}
reject(405, 'Method not allowed');
