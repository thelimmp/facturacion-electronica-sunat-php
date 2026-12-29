<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SunatCpe\AmountInWords;
use SunatCpe\Calculator;
use SunatCpe\HistoryRepository;
use SunatCpe\SunatClient;
use SunatCpe\UblXmlBuilder;
use SunatCpe\Validator;
use SunatCpe\XmlSigner;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $name): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}\n");
    }
}

function assertEq(mixed $actual, mixed $expected, string $name): void
{
    $ok = $actual === $expected;
    assertTrue($ok, $ok ? $name : "{$name} (esperado: " . var_export($expected, true) . ", obtenido: " . var_export($actual, true) . ")");
}

// 1. AmountInWords tests
assertEq(AmountInWords::convert(0.0, 'PEN'), 'CERO CON 00/100 SOLES', 'AmountInWords: 0.00 PEN');
assertEq(AmountInWords::convert(118.0, 'PEN'), 'CIENTO DIECIOCHO CON 00/100 SOLES', 'AmountInWords: 118.00 PEN');
assertEq(AmountInWords::convert(1250.5, 'USD'), 'MIL DOSCIENTOS CINCUENTA CON 50/100 DÓLARES AMERICANOS', 'AmountInWords: 1250.50 USD');
assertEq(AmountInWords::convert(1000000.0, 'PEN'), 'UN MILLÓN DE CON 00/100 SOLES', 'AmountInWords: 1,000,000 PEN');

// 2. Calculator exact rounding tests
$c1 = Calculator::calculateInvoice([
    ['descripcion' => 'Producto A', 'cantidad' => 1, 'precio' => 118.0, 'tipo_igv' => '10'],
], 'PEN');
assertEq($c1['totals']['op_gravadas'], 100.0, 'Calculator: 118.00 gravado -> base 100.00');
assertEq($c1['totals']['igv'], 18.0, 'Calculator: 118.00 gravado -> IGV 18.00');
assertEq($c1['totals']['total'], 118.0, 'Calculator: 118.00 gravado -> total 118.00');

$c2 = Calculator::calculateInvoice([
    ['descripcion' => 'A', 'cantidad' => 3, 'precio' => 10.0, 'tipo_igv' => '10'],
    ['descripcion' => 'B', 'cantidad' => 1, 'precio' => 20.0, 'tipo_igv' => '20'],
    ['descripcion' => 'C', 'cantidad' => 1, 'precio' => 15.0, 'tipo_igv' => '30'],
], 'PEN');
assertEq($c2['totals']['total'], 65.0, 'Calculator: factura mixta grav+exo+ina = 65.00 exacto');
assertEq(round($c2['totals']['op_gravadas'] + $c2['totals']['igv'], 2), 30.0, 'Calculator: sin desfase de centimo (3 x 10.00 = 30.00)');

// 3. Validator & path traversal protection
assertTrue(Validator::isValidDocumentFilename('20123456789-01-F001-1'), 'Validator accepts valid Factura filename');
assertTrue(Validator::isValidDocumentFilename('20123456789-03-B001-42'), 'Validator accepts valid Boleta filename');
assertTrue(!Validator::isValidDocumentFilename('../../etc/passwd'), 'Validator blocks path traversal (../../etc/passwd)');
assertTrue(!Validator::isValidDocumentFilename('20123456789-01-F001-1/../x'), 'Validator blocks embedded traversal');

$badFactura = Validator::validateInvoiceInput([
    'comprobante_tipo' => '01',
    'comprobante_serie' => 'B001',
    'comprobante_correlativo' => '1',
    'cliente_tipodoc' => '1',
    'cliente_nrodoc' => '12345678',
    'cliente_razon' => 'Cliente Test',
    'items' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 10, 'tipo_igv' => '10']],
]);
assertTrue(count($badFactura['errors']) >= 2, 'Validator rejects Factura with B001 series and DNI');

$badCredito = Validator::validateInvoiceInput([
    'comprobante_tipo' => '01',
    'comprobante_serie' => 'F001',
    'comprobante_correlativo' => '1',
    'comprobante_forma_pago' => 'Credito',
    'cliente_tipodoc' => '6',
    'cliente_nrodoc' => '20601234567',
    'cliente_razon' => 'Cliente SAC',
    'items' => [['descripcion' => 'X', 'cantidad' => 1, 'precio' => 100, 'tipo_igv' => '10']],
    'cuotas' => [['monto' => 50, 'fecha' => '2027-01-15']],
]);
assertTrue(count($badCredito['errors']) === 1, 'Validator rejects credit installment sum mismatch');

// 4. UBL 2.1 XML + XMLDSig Sign / Verify / Tamper Detection + Simulator E2E
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sunat_cpe_test_' . uniqid();
$paths = [
    'xml' => $tmpDir . DIRECTORY_SEPARATOR . 'xml',
    'cdr' => $tmpDir . DIRECTORY_SEPARATOR . 'cdr',
    'certs' => $tmpDir . DIRECTORY_SEPARATOR . 'certs',
];
foreach ($paths as $d) {
    mkdir($d, 0775, true);
}

$emisor = [
    'tipodoc' => '6',
    'nrodoc' => '20123456789',
    'razon_social' => 'EMPRESA TEST S.A.C.',
    'nombre_comercial' => 'EMPRESA TEST',
    'direccion' => 'AV. TEST 100',
    'ubigeo' => '210101',
    'departamento' => 'PUNO',
    'provincia' => 'PUNO',
    'distrito' => 'PUNO',
    'pais' => 'PE',
];
$cliente = [
    'tipodoc' => '6',
    'nrodoc' => '20601234567',
    'razon_social' => 'CLIENTE TEST S.A.C.',
    'direccion' => 'JR. LIMA 200',
    'pais' => 'PE',
];
$calcUsd = Calculator::calculateInvoice([
    ['codigo' => 'P1', 'descripcion' => 'Licencia Cloud', 'unidad' => 'ZZ', 'cantidad' => 1, 'precio' => 118.0, 'tipo_igv' => '10'],
], 'USD');
$comprobante = [
    'tipodoc' => '01',
    'serie' => 'F001',
    'correlativo' => '1',
    'fecha_emision' => '2026-12-29',
    'fecha_vencimiento' => '2026-12-29',
    'moneda' => 'USD',
    'forma_pago' => 'Credito',
    'monto_pendiente' => 118.0,
    'total_opgravadas' => $calcUsd['totals']['op_gravadas'],
    'total_opexoneradas' => 0.0,
    'total_opinafectas' => 0.0,
    'igv' => $calcUsd['totals']['igv'],
    'total' => $calcUsd['totals']['total'],
    'total_texto' => $calcUsd['totals']['total_texto'],
];
$cuotas = [['cuota' => 'Cuota001', 'monto' => 118.0, 'fecha' => '2027-01-29']];

$nombreXML = '20123456789-01-F001-1';
$xmlBase = $paths['xml'] . DIRECTORY_SEPARATOR . $nombreXML;
$xmlFile = UblXmlBuilder::buildInvoiceXml($xmlBase, $emisor, $cliente, $comprobante, $calcUsd['items'], $cuotas);
$xmlRaw = file_get_contents($xmlFile) ?: '';
assertTrue(str_contains($xmlRaw, '<cbc:UBLVersionID>2.1</cbc:UBLVersionID>'), 'UblXmlBuilder emits UBLVersionID 2.1');
assertTrue(str_contains($xmlRaw, '<cbc:Amount currencyID="USD">118.00</cbc:Amount>'), 'UblXmlBuilder uses dynamic USD currency in PaymentTerms');

$sunatCfg = [
    'cert_path' => $paths['certs'] . DIRECTORY_SEPARATOR . 'demo.pfx',
    'cert_pass' => 'testpass123',
    'sol_user' => 'MODDATOS',
    'sol_pass' => 'moddatos',
    'beta_url' => 'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService',
    'timeout' => 10,
];
$resp = SunatClient::sendInvoice($emisor, $nombreXML, $paths, 'simulado', $sunatCfg);
assertEq($resp['success'], true, 'SunatClient simulator returns success=true');
assertEq($resp['estado'], 8, 'SunatClient simulator returns estado=8');
assertTrue(!empty($resp['hash_cpe']), 'SunatClient returns non-empty DigestValue hash');
assertTrue(is_file($paths['xml'] . DIRECTORY_SEPARATOR . $nombreXML . '.ZIP'), 'SunatClient generates signed XML ZIP');
assertTrue(is_file($paths['cdr'] . DIRECTORY_SEPARATOR . 'R-' . $nombreXML . '.XML'), 'SunatClient generates CDR XML');
assertTrue(XmlSigner::verify($xmlFile), 'XmlSigner::verify() validates genuine RSA-SHA1 XMLDSig signature');

// Tamper detection test
$tamperedPath = $paths['xml'] . DIRECTORY_SEPARATOR . 'tampered.XML';
file_put_contents($tamperedPath, str_replace('118.00</cbc:PayableAmount>', '999.00</cbc:PayableAmount>', file_get_contents($xmlFile)));
assertTrue(!XmlSigner::verify($tamperedPath), 'XmlSigner::verify() detects tampered PayableAmount');

// HistoryRepository & next correlative
$hist = HistoryRepository::listInvoices($paths['xml'], $paths['cdr']);
assertEq($hist['kpis']['total_emitidos'], 1, 'HistoryRepository counts 1 valid invoice (ignores invalid names)');
assertEq($hist['kpis']['aceptados'], 1, 'HistoryRepository reads CDR ResponseCode=0 as Aceptado');
assertEq(HistoryRepository::getNextCorrelative($paths['xml'], '20123456789', '01', 'F001'), 2, 'HistoryRepository increments next correlative to 2');

// Cleanup temp files
foreach (array_merge(glob($paths['xml'] . '/*') ?: [], glob($paths['cdr'] . '/*') ?: [], glob($paths['certs'] . '/*') ?: []) as $f) {
    @unlink($f);
}
foreach ($paths as $d) {
    @rmdir($d);
}
@rmdir($tmpDir);

echo "\nResumen: {$passed} pasaron, {$failed} fallaron.\n";
exit($failed === 0 ? 0 : 1);
