<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SunatCpe\Calculator;
use SunatCpe\Config;
use SunatCpe\SunatClient;
use SunatCpe\UblXmlBuilder;
use SunatCpe\Validator;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido. Use POST.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $cfg = Config::get();
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $input = str_contains($contentType, 'application/json')
        ? (json_decode(file_get_contents('php://input') ?: '{}', true) ?? [])
        : $_POST;

    // Normalizar formato FormData clásico si no llegó `items`
    if (!isset($input['items']) && isset($input['producto_descripcion']) && is_array($input['producto_descripcion'])) {
        $items = [];
        $count = count($input['producto_descripcion']);
        for ($i = 0; $i < $count; $i++) {
            $items[] = [
                'codigo' => $input['producto_codigo'][$i] ?? '',
                'descripcion' => $input['producto_descripcion'][$i] ?? '',
                'unidad' => $input['producto_unidad'][$i] ?? 'NIU',
                'cantidad' => $input['producto_cantidad'][$i] ?? 0,
                'precio' => $input['producto_precio'][$i] ?? 0,
                'tipo_igv' => $input['producto_tipo_igv'][$i] ?? '10',
            ];
        }
        $input['items'] = $items;
    }

    $validation = Validator::validateInvoiceInput($input);
    if (!empty($validation['errors'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => implode(' ', $validation['errors']),
            'errors' => $validation['errors'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $clean = $validation['data'];
    $moneda = $clean['comprobante']['moneda'];
    $calc = Calculator::calculateInvoice($clean['items'], $moneda);
    $totals = $calc['totals'];

    $comprobante = array_merge($clean['comprobante'], [
        'total_opgravadas' => $totals['op_gravadas'],
        'total_opexoneradas' => $totals['op_exoneradas'],
        'total_opinafectas' => $totals['op_inafectas'],
        'igv' => $totals['igv'],
        'total' => $totals['total'],
        'total_texto' => $totals['total_texto'],
        'monto_pendiente' => $totals['total'],
    ]);

    $emisor = $cfg['emisor'];
    $nombreXML = "{$emisor['nrodoc']}-{$comprobante['tipodoc']}-{$comprobante['serie']}-{$comprobante['correlativo']}";
    $xmlBasePath = $cfg['paths']['xml'] . DIRECTORY_SEPARATOR . $nombreXML;

    // 1. Generar XML UBL 2.1
    UblXmlBuilder::buildInvoiceXml($xmlBasePath, $emisor, $clean['cliente'], $comprobante, $calc['items'], $clean['cuotas']);

    // 2. Firmar XMLDSig, empaquetar ZIP y enviar (Simulado o SUNAT Beta)
    $resp = SunatClient::sendInvoice($emisor, $nombreXML, $cfg['paths'], $clean['modo_envio'], $cfg['sunat']);

    echo json_encode([
        'success' => $resp['success'],
        'modo' => $resp['modo'],
        'estado' => $resp['estado'],
        'estado_mensaje' => $resp['estado_mensaje'],
        'nombreXML' => $nombreXML,
        'hash_cpe' => $resp['hash_cpe'],
        'descripcion' => $resp['descripcion'],
        'nota' => $resp['nota'],
        'codigo_error' => $resp['codigo_error'],
        'mensaje_error' => $resp['mensaje_error'],
        'http_code' => $resp['http_code'],
        'comprobante' => [
            'tipo' => $comprobante['tipodoc'],
            'serie' => $comprobante['serie'],
            'correlativo' => $comprobante['correlativo'],
            'moneda' => $moneda,
            'op_gravadas' => $totals['op_gravadas'],
            'op_exoneradas' => $totals['op_exoneradas'],
            'op_inafectas' => $totals['op_inafectas'],
            'igv' => $totals['igv'],
            'total' => $totals['total'],
            'total_texto' => $totals['total_texto'],
        ],
        'rutas' => [
            'xml' => 'api/descargar.php?tipo=xml&archivo=' . urlencode($nombreXML),
            'zip' => 'api/descargar.php?tipo=zip&archivo=' . urlencode($nombreXML),
            'cdr_xml' => $resp['success'] ? 'api/descargar.php?tipo=cdr_xml&archivo=' . urlencode($nombreXML) : null,
            'cdr_zip' => $resp['success'] ? 'api/descargar.php?tipo=cdr_zip&archivo=' . urlencode($nombreXML) : null,
            'a4' => 'comprobante.php?xml=' . urlencode($nombreXML) . '&formato=a4',
            'ticket' => 'comprobante.php?xml=' . urlencode($nombreXML) . '&formato=ticket',
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error al procesar comprobante: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
