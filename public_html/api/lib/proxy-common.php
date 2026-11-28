<?php

declare(strict_types=1);

function resolvePrivateDir(): string
{
    $candidates = [
        dirname(__DIR__, 3) . '/private',
        dirname(__DIR__, 2) . '/private',
    ];

    foreach ($candidates as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }

    return dirname(__DIR__, 3) . '/private';
}

function loadProxyConfig(): ?array
{
    $privateDir = resolvePrivateDir();
    $candidates = [
        $privateDir . '/camapro-api-config.php',
        dirname(__DIR__, 2) . '/private/camapro-api-config.php',
        dirname(__DIR__, 3) . '/private/camapro-api-config.php',
        dirname(__DIR__) . '/../camapro-api-config.php',
        dirname(__DIR__, 4) . '/camapro-web.local/private/camapro-api-config.php',
    ];

    foreach ($candidates as $path) {
        if (is_readable($path)) {
            $config = require $path;
            return is_array($config) ? $config : null;
        }
    }

    return null;
}

function startProxySession(array $config): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionDir = $config['session_dir'] ?? (resolvePrivateDir() . '/camapro-sessions');
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }

    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }

    session_name($config['session_name'] ?? 'CAMAPRO_GATE');
    session_set_cookie_params([
        'lifetime' => (int) ($config['gate_ttl_seconds'] ?? 3600),
        'path' => '/api',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function proxyRespond(int $status, array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function clientIp(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        if (empty($_SERVER[$key])) {
            continue;
        }
        $value = explode(',', (string) $_SERVER[$key])[0];
        $value = trim($value);
        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }
    }

    return 'UNKNOWN';
}

function normalizeHost(string $host): string
{
    $host = strtolower(trim($host));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;

    return preg_replace('/^www\./', '', $host) ?? $host;
}

function isAllowedBrowserRequest(array $config): bool
{
    $allowed = $config['allowed_origins'] ?? [];
    if ($allowed === []) {
        return true;
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && in_array($origin, $allowed, true)) {
        return true;
    }

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    foreach ($allowed as $allowedOrigin) {
        $base = rtrim($allowedOrigin, '/');
        if ($referer !== '' && ($referer === $base || strpos($referer, $base . '/') === 0)) {
            return true;
        }
    }

    // Same-origin fetch / direct navigation: so khớp host (www ↔ non-www)
    $host = normalizeHost((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return false;
    }

    foreach ($allowed as $allowedOrigin) {
        $parsed = parse_url($allowedOrigin);
        $allowedHost = normalizeHost((string) ($parsed['host'] ?? ''));
        if ($allowedHost !== '' && $host === $allowedHost) {
            return true;
        }
    }

    foreach ($config['trusted_hosts'] ?? [] as $trusted) {
        if ($host === normalizeHost((string) $trusted)) {
            return true;
        }
    }

    foreach ($config['site_hosts'] ?? ['camapro.vn'] as $siteHost) {
        if ($host === normalizeHost((string) $siteHost)) {
            return true;
        }
    }

    // Config dev (localhost/.local) trên server production → tin host thực tế (camapro.vn)
    if (isDevOnlyOriginConfig($allowed) && isPublicSiteHost($host)) {
        return true;
    }

    return false;
}

function isDevOnlyOriginConfig(array $allowed): bool
{
    if ($allowed === []) {
        return false;
    }

    foreach ($allowed as $allowedOrigin) {
        $h = normalizeHost((string) (parse_url($allowedOrigin, PHP_URL_HOST) ?? ''));
        if ($h === '' || $h === 'localhost' || $h === '127.0.0.1') {
            continue;
        }
        $suffix = '.local';
        if (strlen($h) >= strlen($suffix) && substr($h, -strlen($suffix)) === $suffix) {
            continue;
        }

        return false;
    }

    return true;
}

function isPublicSiteHost(string $host): bool
{
    if ($host === '' || $host === 'localhost' || $host === '127.0.0.1') {
        return false;
    }
    $suffix = '.local';
    if (strlen($host) >= strlen($suffix) && substr($host, -strlen($suffix)) === $suffix) {
        return false;
    }

    return true;
}

/** Modern browsers send Sec-Fetch-*; curl/Postman usually omit them. */
function hasStrictBrowserHeaders(): bool
{
    $site = strtolower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    $mode = strtolower($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '');
    $dest = strtolower($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '');

    // Trình duyệt cũ / WebView in-app không gửi Sec-Fetch-* — đã có origin + gate token.
    if ($site === '' && $mode === '' && $dest === '') {
        return true;
    }

    if ($site !== 'same-origin') {
        return false;
    }

    if ($mode !== '' && !in_array($mode, ['cors', 'same-origin', 'navigate'], true)) {
        return false;
    }

    if ($dest !== '' && !in_array($dest, ['empty', 'document'], true)) {
        return false;
    }

    return true;
}

function isSensitiveSmsAction(string $action): bool
{
    static $actions = [
        'register',
        'registerAnonymous',
        'resentcode',
        'resetpass',
        'confirm',
        'confirmresetpass',
        'login',
        'dklamcoso',
        'sendZaloConfirm',
    ];

    return in_array($action, $actions, true);
}

function issueGateToken(): string
{
    return bin2hex(random_bytes(24));
}

function validateGateToken(array $config): ?string
{
    if (empty($config['require_gate_token'])) {
        return null;
    }

    startProxySession($config);

    $header = $_SERVER['HTTP_X_CAMAPRO_GATE'] ?? '';
    $expected = $_SESSION['camapro_gate'] ?? '';
    $issuedAt = (int) ($_SESSION['camapro_gate_at'] ?? 0);
    $ttl = (int) ($config['gate_ttl_seconds'] ?? 3600);

    if ($expected === '' || $header === '') {
        return 'Thiếu mã truy cập. Hãy tải lại trang.';
    }

    if ($issuedAt > 0 && (time() - $issuedAt) > $ttl) {
        return 'Mã truy cập đã hết hạn. Hãy tải lại trang.';
    }

    if (!hash_equals($expected, $header)) {
        return 'Truy cập không hợp lệ.';
    }

    return null;
}

function enforceRateLimit(string $action, array $config): ?string
{
    $limits = $config['rate_limits'] ?? [];
    if (!isset($limits[$action])) {
        return null;
    }

    $rule = $limits[$action];
    $max = (int) ($rule['max'] ?? 0);
    $window = (int) ($rule['window_seconds'] ?? 3600);
    if ($max <= 0 || $window <= 0) {
        return null;
    }

    $ip = clientIp();
    $dir = $config['rate_limit_dir'] ?? (resolvePrivateDir() . '/camapro-rate-limit');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    $file = $dir . '/' . md5($action . '|' . $ip) . '.json';
    $now = time();
    $hits = [];

    if (is_readable($file)) {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded)) {
            $hits = array_values(array_filter($decoded, static fn ($ts) => ($now - (int) $ts) < $window));
        }
    }

    if (count($hits) >= $max) {
        return 'Quá nhiều yêu cầu. Vui lòng thử lại sau.';
    }

    $hits[] = $now;
    file_put_contents($file, json_encode($hits), LOCK_EX);

    return null;
}

function verifyRecaptcha(array $config): ?string
{
    $token = $_POST['g-recaptcha-response'] ?? '';
    if ($token === '') {
        return 'Không lấy được mã Captcha. Hãy tải lại trang và thử lại.';
    }

    $payload = http_build_query([
        'secret' => $config['recaptcha_secret'],
        'response' => $token,
        'remoteip' => clientIp(),
    ]);

    $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);

    $data = json_decode((string) $raw, true);
    if (!is_array($data) || empty($data['success'])) {
        return 'Captcha không hợp lệ, vui lòng thử lại.';
    }

    $minScore = (float) ($config['recaptcha_min_score'] ?? 0.5);
    if (isset($data['score']) && (float) $data['score'] < $minScore) {
        return 'Captcha không đạt, vui lòng thử lại.';
    }

    return null;
}

function forwardPost(string $url, array $headers, array $body, array $config = []): array
{
    $verifySsl = $config['curl_ssl_verify'] ?? true;
    $refreshedToken = '';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($body),
        CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/x-www-form-urlencoded']),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => $verifySsl,
        CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$refreshedToken) {
            $parts = explode(':', $header, 2);
            if (count($parts) === 2 && strtolower(trim($parts[0])) === 'x-refreshed-token') {
                $refreshedToken = trim($parts[1]);
            }
            return strlen($header);
        },
    ]);

    $responseBody = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($responseBody === false) {
        return [502, json_encode(['status' => 'error', 'msg' => 'Không kết nối được API: ' . $error]), ''];
    }

    if ($status < 100) {
        $status = 502;
    }

    return [$status, $responseBody, $refreshedToken];
}
