<?php
/**
 * GET /api/health.php — kiểm tra proxy + config (không cần gate token).
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
requireProxyLib();

$config = loadProxyConfig();

proxyRespond(200, [
    'status' => 'ok',
    'proxy_version' => '2026-07-11',
    'has_config' => $config !== null,
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'origin_ok' => $config !== null && isAllowedBrowserRequest($config),
    'require_gate' => ! empty($config['require_gate_token'] ?? false),
    'lib_path' => __DIR__ . '/lib/proxy-common.php',
]);
