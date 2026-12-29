<?php

declare(strict_types=1);

namespace SunatCpe;

use DOMDocument;
use ZipArchive;

final class SunatClient
{
    public static function sendInvoice(
        array $emisor,
        string $nombreXML,
        array $paths,
        string $mode,
        array $sunatCfg
    ): array {
        $xmlPath = rtrim($paths['xml'], '/\\') . DIRECTORY_SEPARATOR . $nombreXML . '.XML';
        $zipPath = rtrim($paths['xml'], '/\\') . DIRECTORY_SEPARATOR . $nombreXML . '.ZIP';
        $cdrZipPath = rtrim($paths['cdr'], '/\\') . DIRECTORY_SEPARATOR . 'R-' . $nombreXML . '.ZIP';
        $cdrXmlPath = rtrim($paths['cdr'], '/\\') . DIRECTORY_SEPARATOR . 'R-' . $nombreXML . '.XML';

        // 1. Firma digital XMLDSig
        $signResult = XmlSigner::sign($xmlPath, $sunatCfg['cert_path'], $sunatCfg['cert_pass']);
        $hashCpe = $signResult['hash_cpe'];
        $estado = 1;
        $estadoMensaje = 'XML firmado digitalmente ' . date('Y-m-d H:i:s');

        // 2. Comprimir a ZIP
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el archivo ZIP del comprobante.');
        }
        $zip->addFile($xmlPath, $nombreXML . '.XML');
        $zip->close();
        $estado = 2;
        $estadoMensaje = 'XML comprimido en ZIP ' . date('Y-m-d H:i:s');

        // 3. Envío según modo
        if ($mode === 'simulado') {
            $fecha = date('Y-m-d');
            $hora = date('H:i:s');
            $cdrContent = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<ar:ApplicationResponse xmlns:ar="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2" '
                . 'xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" '
                . 'xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
                . '<cbc:UBLVersionID>2.0</cbc:UBLVersionID>'
                . '<cbc:CustomizationID>1.0</cbc:CustomizationID>'
                . '<cbc:ID>SIM-' . htmlspecialchars($nombreXML, ENT_XML1) . '</cbc:ID>'
                . '<cbc:IssueDate>' . $fecha . '</cbc:IssueDate>'
                . '<cbc:IssueTime>' . $hora . '</cbc:IssueTime>'
                . '<cac:DocumentResponse><cac:Response>'
                . '<cbc:ReferenceID>' . htmlspecialchars($nombreXML, ENT_XML1) . '</cbc:ReferenceID>'
                . '<cbc:ResponseCode>0</cbc:ResponseCode>'
                . '<cbc:Description>El comprobante ' . htmlspecialchars($nombreXML, ENT_XML1) . ' ha sido aceptado (Modo Simulador Local).</cbc:Description>'
                . '</cac:Response></cac:DocumentResponse>'
                . '</ar:ApplicationResponse>';

            file_put_contents($cdrXmlPath, $cdrContent);
            $cdrZip = new ZipArchive();
            if ($cdrZip->open($cdrZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                $cdrZip->addFile($cdrXmlPath, 'R-' . $nombreXML . '.XML');
                $cdrZip->close();
            }

            return [
                'success' => true,
                'modo' => 'simulado',
                'estado' => 8,
                'estado_mensaje' => 'CDR generado en modo simulador ' . date('Y-m-d H:i:s'),
                'hash_cpe' => $hashCpe,
                'descripcion' => "El comprobante {$nombreXML} ha sido aceptado (Modo Simulador Local).",
                'nota' => 'Simulación local válida: XML firmado con XMLDSig y empaquetado en ZIP.',
                'codigo_error' => '',
                'mensaje_error' => '',
                'http_code' => 200,
            ];
        }

        // Modo SUNAT Beta real (SOAP sendBill)
        $zipBytes = file_get_contents($zipPath);
        if ($zipBytes === false) {
            throw new \RuntimeException('No se pudo leer el archivo ZIP para envío SOAP.');
        }
        $zipBase64 = base64_encode($zipBytes);
        $fileName = $nombreXML . '.ZIP';
        $soapUser = htmlspecialchars($emisor['nrodoc'] . $sunatCfg['sol_user'], ENT_XML1);
        $soapPass = htmlspecialchars($sunatCfg['sol_pass'], ENT_XML1);

        $soapEnvelope = '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" '
            . 'xmlns:ser="http://service.sunat.gob.pe" '
            . 'xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">'
            . '<soapenv:Header><wsse:Security><wsse:UsernameToken>'
            . '<wsse:Username>' . $soapUser . '</wsse:Username>'
            . '<wsse:Password>' . $soapPass . '</wsse:Password>'
            . '</wsse:UsernameToken></wsse:Security></soapenv:Header>'
            . '<soapenv:Body><ser:sendBill>'
            . '<fileName>' . $fileName . '</fileName>'
            . '<contentFile>' . $zipBase64 . '</contentFile>'
            . '</ser:sendBill></soapenv:Body></soapenv:Envelope>';

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $sunatCfg['beta_url'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $soapEnvelope,
            CURLOPT_HTTPHEADER => ['Content-Type: text/xml; charset=utf-8'],
            CURLOPT_CONNECTTIMEOUT => min(10, (int) $sunatCfg['timeout']),
            CURLOPT_TIMEOUT => (int) $sunatCfg['timeout'],
        ]);

        $output = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrno !== 0 || $output === false) {
            return [
                'success' => false,
                'modo' => 'beta',
                'estado' => 10,
                'estado_mensaje' => 'Error de conexión con SUNAT Beta ' . date('Y-m-d H:i:s'),
                'hash_cpe' => $hashCpe,
                'descripcion' => '',
                'nota' => 'Sugerencia: use "Modo Simulador Local" si SUNAT Beta no responde.',
                'codigo_error' => 'CURL-' . $curlErrno,
                'mensaje_error' => $curlError ?: 'Sin respuesta del servicio SUNAT Beta',
                'http_code' => $httpCode,
            ];
        }

        $descripcion = '';
        $nota = '';
        $codigoError = '';
        $mensajeError = '';

        $prevUseErrors = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $loaded = $doc->loadXML((string) $output);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (!$loaded) {
            return [
                'success' => false,
                'modo' => 'beta',
                'estado' => 10,
                'estado_mensaje' => 'Respuesta no XML de SUNAT Beta ' . date('Y-m-d H:i:s'),
                'hash_cpe' => $hashCpe,
                'descripcion' => '',
                'nota' => '',
                'codigo_error' => 'HTTP-' . $httpCode,
                'mensaje_error' => 'El servicio devolvió una respuesta inválida.',
                'http_code' => $httpCode,
            ];
        }

        $appRespNodes = $doc->getElementsByTagName('applicationResponse');
        if ($httpCode === 200 && $appRespNodes->length > 0) {
            $cdrBinary = base64_decode($appRespNodes->item(0)->nodeValue ?? '', true);
            if ($cdrBinary !== false) {
                file_put_contents($cdrZipPath, $cdrBinary);
                $cdrZip = new ZipArchive();
                if ($cdrZip->open($cdrZipPath) === true) {
                    $cdrZip->extractTo($paths['cdr']);
                    $cdrZip->close();
                }

                if (is_file($cdrXmlPath)) {
                    $prev = libxml_use_internal_errors(true);
                    $docCdr = new DOMDocument();
                    if ($docCdr->load($cdrXmlPath)) {
                        $dNodes = $docCdr->getElementsByTagName('Description');
                        $nNodes = $docCdr->getElementsByTagName('Note');
                        if ($dNodes->length > 0) {
                            $descripcion = trim($dNodes->item(0)->nodeValue ?? '');
                        }
                        if ($nNodes->length > 0) {
                            $nota = trim($nNodes->item(0)->nodeValue ?? '');
                        }
                    }
                    libxml_clear_errors();
                    libxml_use_internal_errors($prev);
                }

                $estado = 8;
                $estadoMensaje = 'Comprobante aceptado por SUNAT Beta ' . date('Y-m-d H:i:s');
            } else {
                $estado = 9;
                $codigoError = 'CDR-DECODE';
                $mensajeError = 'No se pudo decodificar el CDR recibido.';
            }
        } else {
            $fcNodes = $doc->getElementsByTagName('faultcode');
            $fsNodes = $doc->getElementsByTagName('faultstring');
            $codigoError = $fcNodes->length > 0 ? str_replace('soap-env:Client.', '', trim($fcNodes->item(0)->nodeValue ?? '')) : ('HTTP-' . $httpCode);
            $mensajeError = $fsNodes->length > 0 ? trim($fsNodes->item(0)->nodeValue ?? '') : 'Rechazo o error en servicio SUNAT Beta.';
            $estado = $httpCode === 200 ? 9 : 10;
            $estadoMensaje = 'Error/Rechazo de SUNAT Beta ' . date('Y-m-d H:i:s');
        }

        return [
            'success' => ($estado === 8),
            'modo' => 'beta',
            'estado' => $estado,
            'estado_mensaje' => $estadoMensaje,
            'hash_cpe' => $hashCpe,
            'descripcion' => $descripcion,
            'nota' => $nota,
            'codigo_error' => $codigoError,
            'mensaje_error' => $mensajeError,
            'http_code' => $httpCode,
        ];
    }
}
