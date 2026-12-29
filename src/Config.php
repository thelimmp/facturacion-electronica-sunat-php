<?php

declare(strict_types=1);

namespace SunatCpe;

final class Config
{
    private static bool $envLoaded = false;

    public static function loadEnv(string $baseDir): void
    {
        if (self::$envLoaded) {
            return;
        }
        self::$envLoaded = true;

        $envPath = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $value = trim(substr($trimmed, $pos + 1));
            if ($key === '') {
                continue;
            }
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }
            if (getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }
    }

    private static function env(string $key, string $default): string
    {
        $val = getenv($key);
        if ($val === false || $val === '') {
            return $default;
        }
        return $val;
    }

    public static function get(?string $baseDir = null): array
    {
        $root = $baseDir ? rtrim($baseDir, '/\\') : dirname(__DIR__);
        self::loadEnv($root);

        $xmlDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'xml';
        $cdrDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cdr';
        $certDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'certs';

        foreach ([$xmlDir, $cdrDir, $certDir] as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $certRel = self::env('SUNAT_CERT_PATH', 'storage/certs/certificado_demo.pfx');
        $isAbsolute = preg_match('/^([a-zA-Z]:\\\\|\\/|\\\\)/', $certRel) === 1;
        $certPath = $isAbsolute ? $certRel : $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $certRel);

        return [
            'emisor' => [
                'tipodoc' => '6',
                'nrodoc' => self::env('EMISOR_RUC', '20123456789'),
                'razon_social' => self::env('EMISOR_RAZON_SOCIAL', 'MI EMPRESA TECH S.A.C.'),
                'nombre_comercial' => self::env('EMISOR_NOMBRE_COMERCIAL', 'MI EMPRESA TECH'),
                'direccion' => self::env('EMISOR_DIRECCION', 'AV. EL SOL 123 - PUNO'),
                'ubigeo' => self::env('EMISOR_UBIGEO', '210101'),
                'departamento' => self::env('EMISOR_DEPARTAMENTO', 'PUNO'),
                'provincia' => self::env('EMISOR_PROVINCIA', 'PUNO'),
                'distrito' => self::env('EMISOR_DISTRITO', 'PUNO'),
                'pais' => 'PE',
            ],
            'sunat' => [
                'mode' => strtolower(self::env('SUNAT_MODE', 'simulado')) === 'beta' ? 'beta' : 'simulado',
                'sol_user' => self::env('SUNAT_SOL_USER', 'MODDATOS'),
                'sol_pass' => self::env('SUNAT_SOL_PASS', 'moddatos'),
                'beta_url' => self::env('SUNAT_BETA_URL', 'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService'),
                'timeout' => max(5, (int) self::env('SUNAT_TIMEOUT', '20')),
                'cert_path' => $certPath,
                'cert_pass' => self::env('SUNAT_CERT_PASS', 'demo1234'),
            ],
            'paths' => [
                'root' => $root,
                'xml' => $xmlDir,
                'cdr' => $cdrDir,
                'certs' => $certDir,
            ],
        ];
    }
}
