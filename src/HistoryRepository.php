<?php

declare(strict_types=1);

namespace SunatCpe;

final class HistoryRepository
{
    public static function getNextCorrelative(string $xmlDir, string $ruc, string $tipo, string $serie): int
    {
        if (!is_dir($xmlDir)) {
            return 1;
        }
        $prefix = "{$ruc}-{$tipo}-{$serie}-";
        $max = 0;
        foreach (scandir($xmlDir) ?: [] as $file) {
            if (pathinfo($file, PATHINFO_EXTENSION) !== 'XML') {
                continue;
            }
            $base = pathinfo($file, PATHINFO_FILENAME);
            if (str_starts_with($base, $prefix)) {
                $num = (int) substr($base, strlen($prefix));
                if ($num > $max) {
                    $max = $num;
                }
            }
        }
        return $max + 1;
    }

    public static function listInvoices(string $xmlDir, string $cdrDir): array
    {
        $items = [];
        $kpis = [
            'total_emitidos' => 0,
            'aceptados' => 0,
            'rechazados' => 0,
            'facturas' => 0,
            'boletas' => 0,
            'monto_pen' => 0.0,
            'monto_usd' => 0.0,
        ];

        if (!is_dir($xmlDir)) {
            return ['kpis' => $kpis, 'data' => []];
        }

        foreach (scandir($xmlDir) ?: [] as $file) {
            if (strtoupper(pathinfo($file, PATHINFO_EXTENSION)) !== 'XML' || str_starts_with($file, 'R-')) {
                continue;
            }
            $base = pathinfo($file, PATHINFO_FILENAME);
            if (!Validator::isValidDocumentFilename($base)) {
                continue;
            }

            $xmlPath = rtrim($xmlDir, '/\\') . DIRECTORY_SEPARATOR . $file;
            $prev = libxml_use_internal_errors(true);
            $xml = simplexml_load_file($xmlPath);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            if ($xml === false) {
                continue;
            }

            $xml->registerXPathNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
            $xml->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
            $xml->registerXPathNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

            $get = static function (\SimpleXMLElement $el, string $xpath, string $def = ''): string {
                $r = $el->xpath($xpath);
                return ($r && isset($r[0])) ? (string) $r[0] : $def;
            };

            [$ruc, $tipo, $serie, $correlativo] = explode('-', $base);
            $moneda = $get($xml, '//cbc:DocumentCurrencyCode', 'PEN');
            $total = (float) $get($xml, '//cac:LegalMonetaryTotal/cbc:PayableAmount', '0');

            $cdrPath = rtrim($cdrDir, '/\\') . DIRECTORY_SEPARATOR . 'R-' . $base . '.XML';
            $cdrZipExists = is_file(rtrim($cdrDir, '/\\') . DIRECTORY_SEPARATOR . 'R-' . $base . '.ZIP');
            $tieneCdr = is_file($cdrPath);
            $estado = 'Pendiente';
            $descripcionCdr = '';

            if ($tieneCdr) {
                $prevCdr = libxml_use_internal_errors(true);
                $cdr = simplexml_load_file($cdrPath);
                libxml_clear_errors();
                libxml_use_internal_errors($prevCdr);
                if ($cdr !== false) {
                    $cdr->registerXPathNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
                    $cdr->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
                    $code = $get($cdr, '//cbc:ResponseCode', '-1');
                    $estado = $code === '0' ? 'Aceptado' : 'Rechazado';
                    $descripcionCdr = $get($cdr, '//cbc:Description', '');
                }
            }

            $kpis['total_emitidos'] += 1;
            if ($estado === 'Aceptado') {
                $kpis['aceptados'] += 1;
            } elseif ($estado === 'Rechazado') {
                $kpis['rechazados'] += 1;
            }
            if ($tipo === '01') {
                $kpis['facturas'] += 1;
            } else {
                $kpis['boletas'] += 1;
            }
            if ($moneda === 'USD') {
                $kpis['monto_usd'] += $total;
            } else {
                $kpis['monto_pen'] += $total;
            }

            $items[] = [
                'archivo' => $base,
                'ruc_emisor' => $ruc,
                'tipo_documento' => $tipo,
                'serie' => $serie,
                'correlativo' => $correlativo,
                'fecha_emision' => $get($xml, '//cbc:IssueDate'),
                'cliente_doc' => $get($xml, '//cac:AccountingCustomerParty//cbc:ID'),
                'cliente_nombre' => $get($xml, '//cac:AccountingCustomerParty//cbc:RegistrationName'),
                'moneda' => $moneda,
                'total' => number_format($total, 2, '.', ''),
                'estado_sunat' => $estado,
                'descripcion_sunat' => $descripcionCdr,
                'tiene_cdr' => $tieneCdr,
                'hash' => $get($xml, '//ds:DigestValue'),
                'timestamp' => filemtime($xmlPath) ?: 0,
                'rutas' => [
                    'xml' => 'api/descargar.php?tipo=xml&archivo=' . urlencode($base),
                    'zip' => 'api/descargar.php?tipo=zip&archivo=' . urlencode($base),
                    'cdr_xml' => $tieneCdr ? 'api/descargar.php?tipo=cdr_xml&archivo=' . urlencode($base) : null,
                    'cdr_zip' => $cdrZipExists ? 'api/descargar.php?tipo=cdr_zip&archivo=' . urlencode($base) : null,
                    'a4' => 'comprobante.php?xml=' . urlencode($base) . '&formato=a4',
                    'ticket' => 'comprobante.php?xml=' . urlencode($base) . '&formato=ticket',
                ],
            ];
        }

        usort($items, static fn(array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $kpis['monto_pen'] = round($kpis['monto_pen'], 2);
        $kpis['monto_usd'] = round($kpis['monto_usd'], 2);

        return ['kpis' => $kpis, 'data' => $items];
    }
}
