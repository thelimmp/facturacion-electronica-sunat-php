<?php

declare(strict_types=1);

namespace SunatCpe;

final class AmountInWords
{
    private const UNITS = [
        '', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISEIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
    ];

    private const TENS = [
        '', '', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA',
    ];

    private const HUNDREDS = [
        '', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS',
    ];

    public static function convert(float $amount, string $currency = 'PEN'): string
    {
        $negative = $amount < 0;
        $abs = abs($amount);
        $formatted = number_format($abs, 2, '.', '');
        [$intStr, $decStr] = explode('.', $formatted);
        $integer = (int) $intStr;

        $currencyLabel = strtoupper($currency) === 'USD' ? 'DÓLARES AMERICANOS' : 'SOLES';
        $words = $integer === 0 ? 'CERO' : self::convertInteger($integer);

        $prefix = $negative ? 'MENOS ' : '';
        return trim("{$prefix}{$words} CON {$decStr}/100 {$currencyLabel}");
    }

    private static function convertInteger(int $n): string
    {
        if ($n < 20) {
            return self::UNITS[$n];
        }
        if ($n < 30) {
            return $n === 20 ? 'VEINTE' : 'VEINTI' . self::UNITS[$n - 20];
        }
        if ($n < 100) {
            $t = intdiv($n, 10);
            $r = $n % 10;
            return $r === 0 ? self::TENS[$t] : self::TENS[$t] . ' Y ' . self::UNITS[$r];
        }
        if ($n === 100) {
            return 'CIEN';
        }
        if ($n < 1000) {
            $h = intdiv($n, 100);
            $r = $n % 100;
            return $r === 0 ? self::HUNDREDS[$h] : self::HUNDREDS[$h] . ' ' . self::convertInteger($r);
        }
        if ($n < 1000000) {
            $th = intdiv($n, 1000);
            $r = $n % 1000;
            $head = $th === 1 ? 'MIL' : self::convertInteger($th) . ' MIL';
            return $r === 0 ? $head : $head . ' ' . self::convertInteger($r);
        }
        if ($n < 1000000000) {
            $m = intdiv($n, 1000000);
            $r = $n % 1000000;
            $head = $m === 1 ? 'UN MILLÓN' : self::convertInteger($m) . ' MILLONES';
            if ($r === 0) {
                return $head . ' DE';
            }
            return $head . ' ' . self::convertInteger($r);
        }

        return (string) $n;
    }
}
