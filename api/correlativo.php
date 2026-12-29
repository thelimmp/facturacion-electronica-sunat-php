<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/src/bootstrap.php';

use SunatCpe\Config;
use SunatCpe\HistoryRepository;

$cfg = Config::get();
$tipo = (string) ($_GET['tipo'] ?? '01');
$serie = strtoupper(trim((string) ($_GET['serie'] ?? ($tipo === '01' ? 'F001' : 'B001'))));

if (!in_array($tipo, ['01', '03'], true) || preg_match('/^[FB][A-Z0-9]{3}$/', $serie) !== 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Tipo o serie inválidos'], JSON_UNESCAPED_UNICODE);
    exit;
}

$next = HistoryRepository::getNextCorrelative($cfg['paths']['xml'], $cfg['emisor']['nrodoc'], $tipo, $serie);

echo json_encode([
    'success' => true,
    'tipo' => $tipo,
    'serie' => $serie,
    'siguiente' => $next,
], JSON_UNESCAPED_UNICODE);
