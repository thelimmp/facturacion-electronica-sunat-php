<?php

declare(strict_types=1);

namespace SunatCpe;

use DOMDocument;
use DOMElement;
use RuntimeException;

final class XmlSigner
{
    private const DS_NS = 'http://www.w3.org/2000/09/xmldsig#';
    private const C14N_ALG = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    private const ENV_SIG_ALG = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';
    private const RSA_SHA1_ALG = 'http://www.w3.org/2000/09/xmldsig#rsa-sha1';
    private const SHA1_ALG = 'http://www.w3.org/2000/09/xmldsig#sha1';

    private static function findOpenSslConfig(): ?string
    {
        $envConf = getenv('OPENSSL_CONF');
        if ($envConf && is_file($envConf)) {
            return $envConf;
        }
        $candidates = [
            dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
            dirname(PHP_BINARY) . '/openssl.cnf',
            'C:/laragon/bin/php/php-8.1.10-Win32-vs16-x64/extras/ssl/openssl.cnf',
            '/etc/ssl/openssl.cnf',
            '/usr/lib/ssl/openssl.cnf',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    public static function ensureDemoCertificate(string $pfxPath, string $passphrase): string
    {
        if (is_file($pfxPath)) {
            return $pfxPath;
        }

        $dir = dirname($pfxPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $configArgs = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];
        $cnf = self::findOpenSslConfig();
        if ($cnf !== null) {
            $configArgs['config'] = $cnf;
        }

        $privKey = openssl_pkey_new($configArgs);
        if ($privKey === false) {
            throw new RuntimeException('No se pudo generar la clave privada RSA: ' . (openssl_error_string() ?: 'error OpenSSL'));
        }

        $dn = [
            'countryName' => 'PE',
            'stateOrProvinceName' => 'Puno',
            'localityName' => 'Puno',
            'organizationName' => 'SUNAT CPE DEMO',
            'commonName' => '20123456789',
        ];

        $csr = openssl_csr_new($dn, $privKey, $configArgs);
        if ($csr === false) {
            throw new RuntimeException('No se pudo generar CSR: ' . (openssl_error_string() ?: 'error OpenSSL'));
        }

        $x509 = openssl_csr_sign($csr, null, $privKey, 365, $configArgs, 1);
        if ($x509 === false) {
            throw new RuntimeException('No se pudo firmar certificado X.509: ' . (openssl_error_string() ?: 'error OpenSSL'));
        }

        if (!openssl_pkcs12_export_to_file($x509, $pfxPath, $privKey, $passphrase)) {
            throw new RuntimeException('No se pudo exportar archivo PKCS#12 (.pfx): ' . (openssl_error_string() ?: 'error OpenSSL'));
        }

        return $pfxPath;
    }

    public static function sign(string $xmlPath, string $pfxPath, string $passphrase): array
    {
        if (!is_file($xmlPath)) {
            throw new RuntimeException("XML no encontrado para firmar: {$xmlPath}");
        }
        if (!is_file($pfxPath)) {
            self::ensureDemoCertificate($pfxPath, $passphrase);
        }

        $pfxBytes = file_get_contents($pfxPath);
        if ($pfxBytes === false) {
            throw new RuntimeException('No se pudo leer el certificado PKCS#12.');
        }

        $certs = [];
        if (!openssl_pkcs12_read($pfxBytes, $certs, $passphrase)) {
            throw new RuntimeException('No se pudo abrir el certificado (.pfx). Verifique la contraseña.');
        }

        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;
        if (!$doc->load($xmlPath)) {
            throw new RuntimeException('No se pudo cargar el XML para firmar.');
        }

        $extList = $doc->getElementsByTagName('ExtensionContent');
        if ($extList->length === 0) {
            throw new RuntimeException('El XML UBL no contiene <ext:ExtensionContent>.');
        }
        /** @var DOMElement $extNode */
        $extNode = $extList->item(0);

        // Digest sobre el documento canónico ANTES de insertar <ds:Signature>
        $c14nDoc = $doc->documentElement->C14N(false, false);
        $digestValue = base64_encode(sha1($c14nDoc, true));

        // Construir estructura XMLDSig
        $sig = $doc->createElementNS(self::DS_NS, 'ds:Signature');
        $sig->setAttribute('Id', 'SignatureSP');

        $signedInfo = $doc->createElementNS(self::DS_NS, 'ds:SignedInfo');
        $canonMethod = $doc->createElementNS(self::DS_NS, 'ds:CanonicalizationMethod');
        $canonMethod->setAttribute('Algorithm', self::C14N_ALG);
        $signedInfo->appendChild($canonMethod);

        $sigMethod = $doc->createElementNS(self::DS_NS, 'ds:SignatureMethod');
        $sigMethod->setAttribute('Algorithm', self::RSA_SHA1_ALG);
        $signedInfo->appendChild($sigMethod);

        $reference = $doc->createElementNS(self::DS_NS, 'ds:Reference');
        $reference->setAttribute('URI', '');
        $transforms = $doc->createElementNS(self::DS_NS, 'ds:Transforms');
        $transform = $doc->createElementNS(self::DS_NS, 'ds:Transform');
        $transform->setAttribute('Algorithm', self::ENV_SIG_ALG);
        $transforms->appendChild($transform);
        $reference->appendChild($transforms);

        $digestMethod = $doc->createElementNS(self::DS_NS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', self::SHA1_ALG);
        $reference->appendChild($digestMethod);

        $digestValNode = $doc->createElementNS(self::DS_NS, 'ds:DigestValue', $digestValue);
        $reference->appendChild($digestValNode);
        $signedInfo->appendChild($reference);
        $sig->appendChild($signedInfo);

        // Insertar temporalmente para canonicalizar SignedInfo en su contexto de namespaces real
        $extNode->appendChild($sig);
        $c14nSignedInfo = $signedInfo->C14N(false, false);

        $pkey = openssl_pkey_get_private($certs['pkey']);
        if ($pkey === false) {
            throw new RuntimeException('Clave privada inválida dentro del certificado .pfx.');
        }
        $rawSignature = '';
        if (!openssl_sign($c14nSignedInfo, $rawSignature, $pkey, OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('Error al firmar digitalmente SignedInfo.');
        }
        $signatureValue = base64_encode($rawSignature);

        $sig->appendChild($doc->createElementNS(self::DS_NS, 'ds:SignatureValue', $signatureValue));

        // Certificado X.509 limpio (sin cabeceras PEM)
        $cleanCert = preg_replace('/-----BEGIN CERTIFICATE-----|-----END CERTIFICATE-----|\s+/', '', (string) $certs['cert']);
        $keyInfo = $doc->createElementNS(self::DS_NS, 'ds:KeyInfo');
        $x509Data = $doc->createElementNS(self::DS_NS, 'ds:X509Data');
        $x509Data->appendChild($doc->createElementNS(self::DS_NS, 'ds:X509Certificate', (string) $cleanCert));
        $keyInfo->appendChild($x509Data);
        $sig->appendChild($keyInfo);

        $doc->save($xmlPath);

        return [
            'hash_cpe' => $digestValue,
            'firma_cpe' => $signatureValue,
        ];
    }

    public static function verify(string $xmlPath): bool
    {
        if (!is_file($xmlPath)) {
            return false;
        }
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;
        if (!$doc->load($xmlPath)) {
            return false;
        }

        $sigList = $doc->getElementsByTagNameNS(self::DS_NS, 'Signature');
        if ($sigList->length === 0) {
            return false;
        }
        /** @var DOMElement $sigNode */
        $sigNode = $sigList->item(0);

        $digestNodes = $sigNode->getElementsByTagNameNS(self::DS_NS, 'DigestValue');
        $sigValNodes = $sigNode->getElementsByTagNameNS(self::DS_NS, 'SignatureValue');
        $signedInfoNodes = $sigNode->getElementsByTagNameNS(self::DS_NS, 'SignedInfo');
        $certNodes = $sigNode->getElementsByTagNameNS(self::DS_NS, 'X509Certificate');

        if ($digestNodes->length === 0 || $sigValNodes->length === 0 ||
            $signedInfoNodes->length === 0 || $certNodes->length === 0) {
            return false;
        }

        $expectedDigest = trim($digestNodes->item(0)->textContent);
        $rawSignature = base64_decode(trim($sigValNodes->item(0)->textContent), true);
        if ($rawSignature === false) {
            return false;
        }

        // 1. Verificar firma RSA-SHA1 sobre <ds:SignedInfo>
        $c14nSignedInfo = $signedInfoNodes->item(0)->C14N(false, false);
        $pem = "-----BEGIN CERTIFICATE-----\n"
            . chunk_split(preg_replace('/\s+/', '', $certNodes->item(0)->textContent), 64, "\n")
            . "-----END CERTIFICATE-----\n";
        $pubKey = openssl_pkey_get_public($pem);
        if ($pubKey === false) {
            return false;
        }
        $sigOk = openssl_verify($c14nSignedInfo, $rawSignature, $pubKey, OPENSSL_ALGO_SHA1);
        if ($sigOk !== 1) {
            return false;
        }

        // 2. Verificar integridad del documento (DigestValue sin el nodo <ds:Signature>)
        $parent = $sigNode->parentNode;
        $parent->removeChild($sigNode);
        $c14nDoc = $doc->documentElement->C14N(false, false);
        $computedDigest = base64_encode(sha1($c14nDoc, true));

        return hash_equals($expectedDigest, $computedDigest);
    }
}
