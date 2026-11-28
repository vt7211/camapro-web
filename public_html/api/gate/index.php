<?php
/**
 * GET /api/gate — cấp token cho SPA (session + header).
 * Tool spam bắn thẳng POST /api/register sẽ thiếu bước này.
 */

declare(strict_types=1);

require_once __DIR__ . '/../lib/bootstrap.php';
requireProxyLib();

$config = loadProxyConfig();
if ($config === null) {
    proxyRespond(500, ['status' => 'error', 'msg' => 'Proxy chưa cấu hình']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    proxyRespond(405, ['status' => 'error', 'msg' => 'Method not allowed']);
}

// Bootstrap: không check origin — session cookie SameSite=Strict đủ bảo vệ.
// POST /api/* vẫn check origin + gate token.

startProxySession($config);

$token = issueGateToken();
$_SESSION['camapro_gate'] = $token;
$_SESSION['camapro_gate_at'] = time();

proxyRespond(200, [
    'status' => 'success',
    'gate' => $token,
    'expires_in' => (int) ($config['gate_ttl_seconds'] ?? 3600),
]);
