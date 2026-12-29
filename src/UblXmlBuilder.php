<?php

declare(strict_types=1);

namespace SunatCpe;

use DOMDocument;

final class UblXmlBuilder
{
    public static function buildInvoiceXml(
        string $outputPathNoExt,
        array $emisor,
        array $cliente,
        array $comprobante,
        array $items,
        array $cuotas = []
    ): string {
        $moneda = $comprobante['moneda'];
        $fmt2 = static fn(float $n): string => number_format($n, 2, '.', '');
        $fmtUnit = static fn(float $n): string => rtrim(rtrim(number_format($n, 6, '.', ''), '0'), '.') ?: '0.00';
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" '
            . 'xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" '
            . 'xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" '
            . 'xmlns:ds="http://www.w3.org/2000/09/xmldsig#" '
            . 'xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2">'
            . '<ext:UBLExtensions><ext:UBLExtension><ext:ExtensionContent /></ext:UBLExtension></ext:UBLExtensions>'
            . '<cbc:UBLVersionID>2.1</cbc:UBLVersionID>'
            . '<cbc:CustomizationID>2.0</cbc:CustomizationID>'
            . '<cbc:ID>' . $esc($comprobante['serie'] . '-' . $comprobante['correlativo']) . '</cbc:ID>'
            . '<cbc:IssueDate>' . $esc($comprobante['fecha_emision']) . '</cbc:IssueDate>'
            . '<cbc:IssueTime>' . date('H:i:s') . '</cbc:IssueTime>'
            . '<cbc:DueDate>' . $esc($comprobante['fecha_vencimiento']) . '</cbc:DueDate>'
            . '<cbc:InvoiceTypeCode listID="0101">' . $esc($comprobante['tipodoc']) . '</cbc:InvoiceTypeCode>'
            . '<cbc:Note languageLocaleID="1000"><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $comprobante['total_texto']) . ']]></cbc:Note>'
            . '<cbc:DocumentCurrencyCode>' . $esc($moneda) . '</cbc:DocumentCurrencyCode>'
            . '<cac:Signature>'
            . '<cbc:ID>' . $esc($emisor['nrodoc']) . '</cbc:ID>'
            . '<cbc:Note><![CDATA[' . $emisor['nombre_comercial'] . ']]></cbc:Note>'
            . '<cac:SignatoryParty>'
            . '<cac:PartyIdentification><cbc:ID>' . $esc($emisor['nrodoc']) . '</cbc:ID></cac:PartyIdentification>'
            . '<cac:PartyName><cbc:Name><![CDATA[' . $emisor['razon_social'] . ']]></cbc:Name></cac:PartyName>'
            . '</cac:SignatoryParty>'
            . '<cac:DigitalSignatureAttachment><cac:ExternalReference><cbc:URI>#SignatureSP</cbc:URI></cac:ExternalReference></cac:DigitalSignatureAttachment>'
            . '</cac:Signature>'
            . '<cac:AccountingSupplierParty><cac:Party>'
            . '<cac:PartyIdentification><cbc:ID schemeID="' . $esc($emisor['tipodoc']) . '">' . $esc($emisor['nrodoc']) . '</cbc:ID></cac:PartyIdentification>'
            . '<cac:PartyName><cbc:Name><![CDATA[' . $emisor['nombre_comercial'] . ']]></cbc:Name></cac:PartyName>'
            . '<cac:PartyLegalEntity>'
            . '<cbc:RegistrationName><![CDATA[' . $emisor['razon_social'] . ']]></cbc:RegistrationName>'
            . '<cac:RegistrationAddress>'
            . '<cbc:ID>' . $esc($emisor['ubigeo']) . '</cbc:ID>'
            . '<cbc:AddressTypeCode>0000</cbc:AddressTypeCode>'
            . '<cbc:CitySubdivisionName>NONE</cbc:CitySubdivisionName>'
            . '<cbc:CityName>' . $esc($emisor['provincia']) . '</cbc:CityName>'
            . '<cbc:CountrySubentity>' . $esc($emisor['departamento']) . '</cbc:CountrySubentity>'
            . '<cbc:District>' . $esc($emisor['distrito']) . '</cbc:District>'
            . '<cac:AddressLine><cbc:Line><![CDATA[' . $emisor['direccion'] . ']]></cbc:Line></cac:AddressLine>'
            . '<cac:Country><cbc:IdentificationCode>' . $esc($emisor['pais']) . '</cbc:IdentificationCode></cac:Country>'
            . '</cac:RegistrationAddress>'
            . '</cac:PartyLegalEntity>'
            . '</cac:Party></cac:AccountingSupplierParty>'
            . '<cac:AccountingCustomerParty><cac:Party>'
            . '<cac:PartyIdentification><cbc:ID schemeID="' . $esc($cliente['tipodoc']) . '">' . $esc($cliente['nrodoc']) . '</cbc:ID></cac:PartyIdentification>'
            . '<cac:PartyLegalEntity>'
            . '<cbc:RegistrationName><![CDATA[' . $cliente['razon_social'] . ']]></cbc:RegistrationName>'
            . '<cac:RegistrationAddress>'
            . '<cac:AddressLine><cbc:Line><![CDATA[' . $cliente['direccion'] . ']]></cbc:Line></cac:AddressLine>'
            . '<cac:Country><cbc:IdentificationCode>' . $esc($cliente['pais']) . '</cbc:IdentificationCode></cac:Country>'
            . '</cac:RegistrationAddress>'
            . '</cac:PartyLegalEntity>'
            . '</cac:Party></cac:AccountingCustomerParty>';

        if ($comprobante['tipodoc'] === '01') {
            if ($comprobante['forma_pago'] === 'Contado') {
                $xml .= '<cac:PaymentTerms>'
                    . '<cbc:ID>FormaPago</cbc:ID>'
                    . '<cbc:PaymentMeansID>Contado</cbc:PaymentMeansID>'
                    . '</cac:PaymentTerms>';
            } else {
                $pending = (float) ($comprobante['monto_pendiente'] ?? $comprobante['total']);
                $xml .= '<cac:PaymentTerms>'
                    . '<cbc:ID>FormaPago</cbc:ID>'
                    . '<cbc:PaymentMeansID>Credito</cbc:PaymentMeansID>'
                    . '<cbc:Amount currencyID="' . $esc($moneda) . '">' . $fmt2($pending) . '</cbc:Amount>'
                    . '</cac:PaymentTerms>';
                foreach ($cuotas as $c) {
                    $xml .= '<cac:PaymentTerms>'
                        . '<cbc:ID>FormaPago</cbc:ID>'
                        . '<cbc:PaymentMeansID>' . $esc($c['cuota']) . '</cbc:PaymentMeansID>'
                        . '<cbc:Amount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $c['monto']) . '</cbc:Amount>'
                        . '<cbc:PaymentDueDate>' . $esc($c['fecha']) . '</cbc:PaymentDueDate>'
                        . '</cac:PaymentTerms>';
                }
            }
        }

        $xml .= '<cac:TaxTotal><cbc:TaxAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['igv']) . '</cbc:TaxAmount>';

        if ((float) $comprobante['total_opgravadas'] > 0) {
            $xml .= '<cac:TaxSubtotal>'
                . '<cbc:TaxableAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['total_opgravadas']) . '</cbc:TaxableAmount>'
                . '<cbc:TaxAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['igv']) . '</cbc:TaxAmount>'
                . '<cac:TaxCategory><cac:TaxScheme>'
                . '<cbc:ID>1000</cbc:ID><cbc:Name>IGV</cbc:Name><cbc:TaxTypeCode>VAT</cbc:TaxTypeCode>'
                . '</cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>';
        }
        if ((float) $comprobante['total_opexoneradas'] > 0) {
            $xml .= '<cac:TaxSubtotal>'
                . '<cbc:TaxableAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['total_opexoneradas']) . '</cbc:TaxableAmount>'
                . '<cbc:TaxAmount currencyID="' . $esc($moneda) . '">0.00</cbc:TaxAmount>'
                . '<cac:TaxCategory><cbc:ID>E</cbc:ID><cac:TaxScheme>'
                . '<cbc:ID>9997</cbc:ID><cbc:Name>EXO</cbc:Name><cbc:TaxTypeCode>VAT</cbc:TaxTypeCode>'
                . '</cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>';
        }
        if ((float) $comprobante['total_opinafectas'] > 0) {
            $xml .= '<cac:TaxSubtotal>'
                . '<cbc:TaxableAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['total_opinafectas']) . '</cbc:TaxableAmount>'
                . '<cbc:TaxAmount currencyID="' . $esc($moneda) . '">0.00</cbc:TaxAmount>'
                . '<cac:TaxCategory><cbc:ID>O</cbc:ID><cac:TaxScheme>'
                . '<cbc:ID>9998</cbc:ID><cbc:Name>INA</cbc:Name><cbc:TaxTypeCode>FRE</cbc:TaxTypeCode>'
                . '</cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>';
        }
        $xml .= '</cac:TaxTotal>';

        $lineExtension = (float) $comprobante['total_opgravadas']
            + (float) $comprobante['total_opexoneradas']
            + (float) $comprobante['total_opinafectas'];

        $xml .= '<cac:LegalMonetaryTotal>'
            . '<cbc:LineExtensionAmount currencyID="' . $esc($moneda) . '">' . $fmt2($lineExtension) . '</cbc:LineExtensionAmount>'
            . '<cbc:TaxInclusiveAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['total']) . '</cbc:TaxInclusiveAmount>'
            . '<cbc:PayableAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $comprobante['total']) . '</cbc:PayableAmount>'
            . '</cac:LegalMonetaryTotal>';

        foreach ($items as $item) {
            $xml .= '<cac:InvoiceLine>'
                . '<cbc:ID>' . (int) $item['item'] . '</cbc:ID>'
                . '<cbc:InvoicedQuantity unitCode="' . $esc($item['unidad']) . '">' . $fmt2((float) $item['cantidad']) . '</cbc:InvoicedQuantity>'
                . '<cbc:LineExtensionAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $item['valor_total']) . '</cbc:LineExtensionAmount>'
                . '<cac:PricingReference><cac:AlternativeConditionPrice>'
                . '<cbc:PriceAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $item['precio_unitario']) . '</cbc:PriceAmount>'
                . '<cbc:PriceTypeCode>' . $esc($item['tipo_precio']) . '</cbc:PriceTypeCode>'
                . '</cac:AlternativeConditionPrice></cac:PricingReference>'
                . '<cac:TaxTotal>'
                . '<cbc:TaxAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $item['igv']) . '</cbc:TaxAmount>'
                . '<cac:TaxSubtotal>'
                . '<cbc:TaxableAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $item['valor_total']) . '</cbc:TaxableAmount>'
                . '<cbc:TaxAmount currencyID="' . $esc($moneda) . '">' . $fmt2((float) $item['igv']) . '</cbc:TaxAmount>'
                . '<cac:TaxCategory>'
                . '<cbc:Percent>' . $esc($item['porcentaje_igv']) . '</cbc:Percent>'
                . '<cbc:TaxExemptionReasonCode>' . $esc($item['tipo_afectacion_igv']) . '</cbc:TaxExemptionReasonCode>'
                . '<cac:TaxScheme>'
                . '<cbc:ID>' . $esc($item['codigo_tipo_tributo']) . '</cbc:ID>'
                . '<cbc:Name>' . $esc($item['nombre_tributo']) . '</cbc:Name>'
                . '<cbc:TaxTypeCode>' . $esc($item['tipo_tributo']) . '</cbc:TaxTypeCode>'
                . '</cac:TaxScheme>'
                . '</cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>'
                . '<cac:Item>'
                . '<cbc:Description><![CDATA[' . $item['descripcion'] . ']]></cbc:Description>'
                . '<cac:SellersItemIdentification><cbc:ID>' . $esc($item['codigo']) . '</cbc:ID></cac:SellersItemIdentification>'
                . '</cac:Item>'
                . '<cac:Price><cbc:PriceAmount currencyID="' . $esc($moneda) . '">' . $fmtUnit((float) $item['valor_unitario']) . '</cbc:PriceAmount></cac:Price>'
                . '</cac:InvoiceLine>';
        }

        $xml .= '</Invoice>';

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;
        if (!$doc->loadXML($xml)) {
            throw new \RuntimeException('No se pudo construir un XML UBL 2.1 válido.');
        }

        $targetPath = $outputPathNoExt . '.XML';
        $doc->save($targetPath);
        return $targetPath;
    }
}
