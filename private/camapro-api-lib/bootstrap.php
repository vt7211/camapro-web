<?php

declare(strict_types=1);

function requireProxyLib(): void
{
    $candidates = [
        __DIR__ . '/proxy-common.php',
        dirname(__DIR__, 2) . '/private/camapro-api-lib/proxy-common.php',
        dirname(__DIR__, 3) . '/frontend/deploy/camapro-vn-api-proxy/lib/proxy-common.php',
    ];

    foreach ($candidates as $path) {
        if (is_readable($path)) {
            require_once $path;
            return;
        }
    }

    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode(['status' => 'error', 'msg' => 'Thiếu proxy-common.php'], JSON_UNESCAPED_UNICODE);
    exit;
}
