<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/src/bootstrap.php';

use SunatCpe\Config;
use SunatCpe\HistoryRepository;

$cfg = Config::get();
$result = HistoryRepository::listInvoices($cfg['paths']['xml'], $cfg['paths']['cdr']);

echo json_encode([
    'success' => true,
    'kpis' => $result['kpis'],
    'data' => $result['data'],
], JSON_UNESCAPED_UNICODE);
