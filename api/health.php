<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/src/bootstrap.php';

use SunatCpe\Config;

$cfg = Config::get();
$requiredExts = ['openssl', 'zip', 'dom', 'curl', 'simplexml', 'mbstring'];
$exts = [];
$allOk = true;
foreach ($requiredExts as $ext) {
    $loaded = extension_loaded($ext);
    $exts[$ext] = $loaded;
    if (!$loaded) {
        $allOk = false;
    }
}

http_response_code($allOk ? 200 : 500);
echo json_encode([
    'success' => $allOk,
    'status' => $allOk ? 'healthy' : 'missing_extensions',
    'php_version' => PHP_VERSION,
    'default_mode' => $cfg['sunat']['mode'],
    'emisor' => [
        'ruc' => $cfg['emisor']['nrodoc'],
        'razon_social' => $cfg['emisor']['razon_social'],
        'nombre_comercial' => $cfg['emisor']['nombre_comercial'],
    ],
    'extensions' => $exts,
    'timestamp' => date('Y-m-d H:i:s'),
], JSON_UNESCAPED_UNICODE);
