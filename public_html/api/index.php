<?php
/**
 * Camapro SPA API proxy — DirectAdmin / Apache
 *
 * Browser → https://camapro.vn/api/{action}
 * Proxy   → backend + x-app-key (server-side only)
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
requireProxyLib();

$config = loadProxyConfig();
if ($config === null) {
    proxyRespond(500, ['status' => 'error', 'msg' => 'Proxy chưa cấu hình']);
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    proxyRespond(405, ['status' => 'error', 'msg' => 'Method not allowed']);
}

$action = resolveAction();
if ($action === '' || !isAllowedAction($action)) {
    proxyRespond(404, ['status' => 'error', 'msg' => 'Unknown action']);
}

if (!empty($config['require_browser_origin']) && !isAllowedBrowserRequest($config)) {
    proxyRespond(403, ['status' => 'error', 'msg' => 'Truy cập không hợp lệ']);
}

$gateError = validateGateToken($config);
if ($action !== 'clientLog' && $gateError !== null) {
    proxyRespond(403, ['status' => 'error', 'msg' => $gateError]);
}

if (isSensitiveSmsAction($action)) {
    if (!empty($config['require_sec_fetch']) && !hasStrictBrowserHeaders()) {
        proxyRespond(403, ['status' => 'error', 'msg' => 'Truy cập không hợp lệ']);
    }

    $rateError = enforceRateLimit($action, $config);
    if ($rateError !== null) {
        proxyRespond(429, ['status' => 'error', 'msg' => $rateError]);
    }
}

if ($action === 'register' && !empty($config['recaptcha_secret'])) {
    $captchaError = verifyRecaptcha($config);
    if ($captchaError !== null) {
        proxyRespond(400, ['status' => 'error', 'msg' => $captchaError]);
    }
}

$body = array_merge($_GET, $_POST);
unset($body['action']);

if (!empty($config['forward_client_ip'])) {
    $body['ip'] = clientIp();
}

$targetUrl = rtrim($config['domain_api'], '/') . '/' . rawurlencode($action);

$forwardHeaders = [
    'Accept: application/json',
    'x-app-key: ' . $config['x_app_key'],
];

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($authorization === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $authorization = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
}
if ($authorization !== '') {
    $forwardHeaders[] = 'Authorization: ' . $authorization;
}

[$status, $responseBody, $refreshedToken] = forwardPost($targetUrl, $forwardHeaders, $body, $config);

http_response_code($status);
header('Content-Type: application/json; charset=utf-8');
if (!empty($refreshedToken)) {
    header('X-Refreshed-Token: ' . $refreshedToken);
    header('Access-Control-Expose-Headers: X-Refreshed-Token');
}
echo $responseBody;
exit;

function resolveAction(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (preg_match('#/api/([a-zA-Z0-9_-]+)#', $uri, $matches)) {
        return $matches[1];
    }

    return '';
}

function isAllowedAction(string $action): bool
{
    static $allowed = [
        'home',
        'morehome',
        'login',
        'register',
        'registerAnonymous',
        'confirm',
        'resentcode',
        'resetpass',
        'confirmresetpass',
        'logout',
        'user',
        'edituser',
        'setLocale',
        'getsetting',
        'dklamcoso',
        'getnews',
        'searchNews',
        'single',
        'slug',
        'findnear',
        'detailcoso',
        'detaildeal',
        'detailcombo',
        'getcode',
        'get-moi-lay-code',
        'addfavourite',
        'listfavourite',
        'listcode',
        'lichsupoint',
        'lichSuDiemThuong',
        'buyvip',
        'danhgiacode',
        'lydohethan',
        'listgame',
        'checkPlay',
        'getvongquay',
        'doiluotquay',
        'diemdanhCheckin',
        'sendZaloConfirm',
        'confirmZaloConfirm',
        'clientLog',
    ];

    return in_array($action, $allowed, true);
}
