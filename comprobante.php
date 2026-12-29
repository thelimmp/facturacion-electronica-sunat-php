<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use SunatCpe\Config;
use SunatCpe\Validator;

$nombreXML = (string) ($_GET['xml'] ?? '');
$formato = strtolower((string) ($_GET['formato'] ?? 'a4')) === 'ticket' ? 'ticket' : 'a4';

if (!Validator::isValidDocumentFilename($nombreXML)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Error: nombre de comprobante inválido.';
    exit;
}

$cfg = Config::get();
$rutaXml = $cfg['paths']['xml'] . DIRECTORY_SEPARATOR . $nombreXML . '.XML';
$rutaCdr = $cfg['paths']['cdr'] . DIRECTORY_SEPARATOR . 'R-' . $nombreXML . '.XML';

if (!is_file($rutaXml)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Error: comprobante XML no encontrado.';
    exit;
}

$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

$xml = simplexml_load_file($rutaXml);
if ($xml === false) {
    http_response_code(500);
    echo 'Error al leer el XML.';
    exit;
}

$xml->registerXPathNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
$xml->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
$xml->registerXPathNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

$xp = static function (\SimpleXMLElement $el, string $q, string $def = ''): string {
    $r = $el->xpath($q);
    return ($r && isset($r[0])) ? (string) $r[0] : $def;
};

[$emisorRuc, $tipoDoc, $serie, $correlativo] = explode('-', $nombreXML);
$tituloDoc = $tipoDoc === '01' ? 'FACTURA ELECTRÓNICA' : 'BOLETA DE VENTA ELECTRÓNICA';

$emisorNombre = $xp($xml, '//cac:AccountingSupplierParty//cbc:RegistrationName');
$emisorDir = $xp($xml, '//cac:AccountingSupplierParty//cac:AddressLine/cbc:Line');

$cliTipo = $xp($xml, '//cac:AccountingCustomerParty//cac:PartyIdentification/cbc:ID/@schemeID', '1');
$cliDoc = $xp($xml, '//cac:AccountingCustomerParty//cbc:ID');
$cliNombre = $xp($xml, '//cac:AccountingCustomerParty//cbc:RegistrationName');
$cliDir = $xp($xml, '//cac:AccountingCustomerParty//cac:AddressLine/cbc:Line');

$fechaEmision = $xp($xml, '//cbc:IssueDate');
$moneda = $xp($xml, '//cbc:DocumentCurrencyCode', 'PEN');
$simbolo = $moneda === 'USD' ? 'US$' : 'S/';
$totalLetras = $xp($xml, '//cbc:Note');
$formaPago = $xp($xml, '//cac:PaymentTerms[1]/cbc:PaymentMeansID', 'Contado');

$opGravadas = $xp($xml, '//cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory/cac:TaxScheme/cbc:ID="1000"]/cbc:TaxableAmount', '0.00');
$igv = $xp($xml, '//cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory/cac:TaxScheme/cbc:ID="1000"]/cbc:TaxAmount', '0.00');
$opExoneradas = $xp($xml, '//cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory/cac:TaxScheme/cbc:ID="9997"]/cbc:TaxableAmount', '0.00');
$opInafectas = $xp($xml, '//cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory/cac:TaxScheme/cbc:ID="9998"]/cbc:TaxableAmount', '0.00');
$total = $xp($xml, '//cac:LegalMonetaryTotal/cbc:PayableAmount', '0.00');
$hash = $xp($xml, '//ds:DigestValue', '');

$items = $xml->xpath('//cac:InvoiceLine') ?: [];
$cuotas = $xml->xpath('//cac:PaymentTerms[cbc:PaymentDueDate]') ?: [];

$estadoSunat = 'PENDIENTE';
$descCdr = '';
if (is_file($rutaCdr)) {
    $cdr = simplexml_load_file($rutaCdr);
    if ($cdr !== false) {
        $cdr->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $code = $xp($cdr, '//cbc:ResponseCode', '-1');
        $estadoSunat = $code === '0' ? 'ACEPTADO POR SUNAT' : 'RECHAZADO';
        $descCdr = $xp($cdr, '//cbc:Description', '');
    }
}

// Cadena oficial QR SUNAT:
// RUC|TIPO|SERIE|CORRELATIVO|IGV|TOTAL|FECHA|TIPODOC_CLI|NRODOC_CLI|HASH|
$qrPayload = implode('|', [
    $emisorRuc,
    $tipoDoc,
    $serie,
    $correlativo,
    number_format((float) $igv, 2, '.', ''),
    number_format((float) $total, 2, '.', ''),
    $fechaEmision,
    $cliTipo,
    $cliDoc,
    $hash,
    '',
]);
?>
<!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= $esc($tituloDoc . ' ' . $serie . '-' . $correlativo) ?></title>
    <style>
      * { box-sizing: border-box; }
      body { font-family: 'Segoe UI', Arial, sans-serif; margin: 0; padding: 24px; background: #e2e8f0; color: #0f172a; }
      .toolbar { max-width: <?= $formato === 'ticket' ? '340px' : '820px' ?>; margin: 0 auto 14px; display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
      .toolbar a, .toolbar button { text-decoration: none; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; padding: 8px 14px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; }
      .toolbar button.primary { background: #2563eb; color: #fff; border-color: #2563eb; }
      .sheet { max-width: <?= $formato === 'ticket' ? '340px' : '820px' ?>; margin: 0 auto; background: #fff; padding: <?= $formato === 'ticket' ? '18px' : '32px' ?>; border-radius: 10px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12); font-size: <?= $formato === 'ticket' ? '11px' : '13px' ?>; }
      .head { display: flex; <?= $formato === 'ticket' ? 'flex-direction: column; text-align: center; gap: 10px;' : 'justify-content: space-between; align-items: stretch; gap: 16px;' ?> border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 16px; }
      .doc-box { border: 2px solid #0f172a; border-radius: 8px; padding: 10px 14px; text-align: center; min-width: <?= $formato === 'ticket' ? 'auto' : '240px' ?>; }
      .doc-box .ruc { font-weight: 700; font-size: 1.05em; }
      .doc-box .title { color: #b91c1c; font-weight: 800; margin: 4px 0; font-size: 1.05em; }
      .doc-box .num { font-weight: 700; font-size: 1.15em; }
      .info { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; display: grid; gap: 4px; }
      table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
      th, td { border-bottom: 1px solid #e2e8f0; padding: 7px 6px; text-align: left; }
      th { background: #0f172a; color: #fff; font-size: 0.88em; }
      .num-col { text-align: right; font-variant-numeric: tabular-nums; }
      .totals { margin-left: auto; max-width: <?= $formato === 'ticket' ? '100%' : '290px' ?>; display: grid; gap: 4px; }
      .totals .row { display: flex; justify-content: space-between; padding: 2px 0; }
      .totals .grand { border-top: 2px solid #0f172a; margin-top: 4px; padding-top: 6px; font-size: 1.15em; font-weight: 800; }
      .letters { margin: 12px 0; padding: 8px 10px; background: #f1f5f9; border-radius: 6px; font-weight: 600; font-size: 0.92em; }
      .footer-grid { display: flex; <?= $formato === 'ticket' ? 'flex-direction: column; align-items: center; text-align: center;' : 'justify-content: space-between; align-items: center;' ?> gap: 16px; border-top: 1px dashed #94a3b8; padding-top: 14px; margin-top: 14px; }
      .badge { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 0.82em; font-weight: 700; background: <?= str_contains($estadoSunat, 'ACEPTADO') ? '#dcfce7; color: #166534' : '#fee2e2; color: #991b1b' ?>; }
      .hash { font-family: Consolas, monospace; font-size: 0.82em; word-break: break-all; color: #334155; }
      #qrcode { width: 112px; height: 112px; flex-shrink: 0; }
      @media print {
        body { background: #fff; padding: 0; }
        .toolbar { display: none; }
        .sheet { box-shadow: none; border-radius: 0; max-width: none; }
      }
    </style>
  </head>
  <body>
    <div class="toolbar">
      <a href="comprobante.php?xml=<?= $esc(urlencode($nombreXML)) ?>&formato=a4">Vista A4</a>
      <a href="comprobante.php?xml=<?= $esc(urlencode($nombreXML)) ?>&formato=ticket">Ticket 80mm</a>
      <a href="api/descargar.php?tipo=xml&archivo=<?= $esc(urlencode($nombreXML)) ?>">XML</a>
      <?php if (is_file($rutaCdr)): ?>
        <a href="api/descargar.php?tipo=cdr_xml&archivo=<?= $esc(urlencode($nombreXML)) ?>">CDR</a>
      <?php endif; ?>
      <button type="button" class="primary" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>

    <div class="sheet">
      <div class="head">
        <div>
          <h1 style="margin:0 0 4px;font-size:1.3em;"><?= $esc($emisorNombre) ?></h1>
          <div><?= $esc($emisorDir) ?></div>
          <div style="margin-top:6px;"><span class="badge"><?= $esc($estadoSunat) ?></span></div>
        </div>
        <div class="doc-box">
          <div class="ruc">R.U.C. <?= $esc($emisorRuc) ?></div>
          <div class="title"><?= $esc($tituloDoc) ?></div>
          <div class="num"><?= $esc($serie . '-' . str_pad($correlativo, 8, '0', STR_PAD_LEFT)) ?></div>
        </div>
      </div>

      <div class="info">
        <div><strong>Cliente:</strong> <?= $esc($cliNombre) ?></div>
        <div><strong><?= $cliTipo === '6' ? 'RUC' : ($cliTipo === '1' ? 'DNI' : 'Doc.') ?>:</strong> <?= $esc($cliDoc) ?></div>
        <div><strong>Dirección:</strong> <?= $esc($cliDir) ?></div>
        <div><strong>Fecha emisión:</strong> <?= $esc($fechaEmision) ?> &nbsp;|&nbsp; <strong>Moneda:</strong> <?= $esc($moneda) ?> &nbsp;|&nbsp; <strong>Pago:</strong> <?= $esc($formaPago) ?></div>
      </div>

      <table>
        <thead>
          <tr>
            <th>Cant.</th>
            <th>Descripción</th>
            <?php if ($formato !== 'ticket'): ?><th class="num-col">P. Unit.</th><?php endif; ?>
            <th class="num-col">Importe</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $line): ?>
            <?php
              $line->registerXPathNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
              $line->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
              $qty = (float) $xp($line, 'cbc:InvoicedQuantity', '1');
              $desc = $xp($line, 'cac:Item/cbc:Description');
              $pUnit = (float) $xp($line, 'cac:PricingReference/cac:AlternativeConditionPrice/cbc:PriceAmount', '0');
              $imp = $qty * $pUnit;
            ?>
            <tr>
              <td><?= number_format($qty, 2) ?></td>
              <td><?= $esc($desc) ?></td>
              <?php if ($formato !== 'ticket'): ?><td class="num-col"><?= $simbolo ?> <?= number_format($pUnit, 2) ?></td><?php endif; ?>
              <td class="num-col"><?= $simbolo ?> <?= number_format($imp, 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="totals">
        <?php if ((float) $opGravadas > 0): ?>
          <div class="row"><span>Op. Gravadas:</span><span><?= $simbolo ?> <?= number_format((float) $opGravadas, 2) ?></span></div>
        <?php endif; ?>
        <?php if ((float) $opExoneradas > 0): ?>
          <div class="row"><span>Op. Exoneradas:</span><span><?= $simbolo ?> <?= number_format((float) $opExoneradas, 2) ?></span></div>
        <?php endif; ?>
        <?php if ((float) $opInafectas > 0): ?>
          <div class="row"><span>Op. Inafectas:</span><span><?= $simbolo ?> <?= number_format((float) $opInafectas, 2) ?></span></div>
        <?php endif; ?>
        <div class="row"><span>IGV (18%):</span><span><?= $simbolo ?> <?= number_format((float) $igv, 2) ?></span></div>
        <div class="row grand"><span>TOTAL:</span><span><?= $simbolo ?> <?= number_format((float) $total, 2) ?></span></div>
      </div>

      <div class="letters">SON: <?= $esc($totalLetras) ?></div>

      <?php if (count($cuotas) > 0): ?>
        <div class="info">
          <strong>Cronograma de cuotas:</strong>
          <?php foreach ($cuotas as $c): ?>
            <?php
              $c->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
              echo '<div>' . $esc($xp($c, 'cbc:PaymentMeansID')) . ' — ' . $simbolo . ' ' . number_format((float) $xp($c, 'cbc:Amount', '0'), 2) . ' (Vence: ' . $esc($xp($c, 'cbc:PaymentDueDate')) . ')</div>';
            ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="footer-grid">
        <div id="qrcode" title="Código QR Oficial SUNAT"></div>
        <div>
          <div style="font-weight:700;margin-bottom:4px;">Representación impresa del comprobante electrónico</div>
          <div class="hash"><strong>DigestValue (Hash):</strong> <?= $esc($hash ?: 'Sin firma') ?></div>
          <?php if ($descCdr !== ''): ?>
            <div style="margin-top:4px;font-size:0.9em;color:#475569;"><?= $esc($descCdr) ?></div>
          <?php endif; ?>
          <div style="margin-top:4px;font-size:0.78em;color:#64748b;word-break:break-all;">
            QR: <?= $esc($qrPayload) ?>
          </div>
        </div>
      </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script>
      (function () {
        var box = document.getElementById('qrcode');
        var payload = <?= json_encode($qrPayload, JSON_UNESCAPED_UNICODE) ?>;
        if (window.QRCode && box) {
          new QRCode(box, { text: payload, width: 112, height: 112, correctLevel: QRCode.CorrectLevel.M });
        } else if (box) {
          box.style.border = '1px solid #94a3b8';
          box.style.display = 'grid';
          box.style.placeItems = 'center';
          box.style.fontSize = '10px';
          box.style.textAlign = 'center';
          box.textContent = 'QR SUNAT (offline)';
        }
      })();
    </script>
  </body>
</html>
