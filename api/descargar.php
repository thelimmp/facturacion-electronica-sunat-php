<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SunatCpe\Config;
use SunatCpe\Validator;

$tipo = (string) ($_GET['tipo'] ?? '');
$archivo = (string) ($_GET['archivo'] ?? '');

if (!Validator::isValidDocumentFilename($archivo)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Nombre de comprobante inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$cfg = Config::get();
$map = [
    'xml' => [$cfg['paths']['xml'] . DIRECTORY_SEPARATOR . $archivo . '.XML', $archivo . '.XML', 'application/xml'],
    'zip' => [$cfg['paths']['xml'] . DIRECTORY_SEPARATOR . $archivo . '.ZIP', $archivo . '.ZIP', 'application/zip'],
    'cdr_xml' => [$cfg['paths']['cdr'] . DIRECTORY_SEPARATOR . 'R-' . $archivo . '.XML', 'R-' . $archivo . '.XML', 'application/xml'],
    'cdr_zip' => [$cfg['paths']['cdr'] . DIRECTORY_SEPARATOR . 'R-' . $archivo . '.ZIP', 'R-' . $archivo . '.ZIP', 'application/zip'],
];

if (!isset($map[$tipo])) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Tipo de archivo inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

[$path, $downloadName, $mime] = $map[$tipo];
$realPath = realpath($path);
$allowedBase = realpath($tipo === 'xml' || $tipo === 'zip' ? $cfg['paths']['xml'] : $cfg['paths']['cdr']);

if ($realPath === false || $allowedBase === false || !str_starts_with($realPath, $allowedBase) || !is_file($realPath)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Archivo no encontrado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($realPath));
readfile($realPath);
