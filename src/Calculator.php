<?php

declare(strict_types=1);

namespace SunatCpe;

final class Calculator
{
    private const IGV_RATE = 0.18;

    public static function calculateInvoice(array $rawItems, string $currency = 'PEN'): array
    {
        $items = [];
        $totalGravadas = 0.0;
        $totalExoneradas = 0.0;
        $totalInafectas = 0.0;
        $totalIgv = 0.0;

        foreach (array_values($rawItems) as $idx => $raw) {
            $cantidad = round((float) ($raw['cantidad'] ?? 0), 4);
            $precioUnitario = round((float) ($raw['precio'] ?? 0), 4);
            $tipoIgv = (string) ($raw['tipo_igv'] ?? '10');
            $lineTotal = round($precioUnitario * $cantidad, 2);

            if ($tipoIgv === '10') {
                // Gravado: deriva base imponible e IGV desde el total con IGV para evitar desfase de 0.01
                $valorTotal = round($lineTotal / (1 + self::IGV_RATE), 2);
                $igvItem = round($lineTotal - $valorTotal, 2);
                $valorUnitario = round($precioUnitario / (1 + self::IGV_RATE), 6);
                $totalGravadas += $valorTotal;
                $totalIgv += $igvItem;
                $codigoTributo = '1000';
                $nombreTributo = 'IGV';
                $tipoTributo = 'VAT';
                $porcentajeIgv = '18';
            } elseif ($tipoIgv === '20') {
                $valorTotal = $lineTotal;
                $igvItem = 0.0;
                $valorUnitario = round($precioUnitario, 6);
                $totalExoneradas += $valorTotal;
                $codigoTributo = '9997';
                $nombreTributo = 'EXO';
                $tipoTributo = 'VAT';
                $porcentajeIgv = '0';
            } else {
                $tipoIgv = '30';
                $valorTotal = $lineTotal;
                $igvItem = 0.0;
                $valorUnitario = round($precioUnitario, 6);
                $totalInafectas += $valorTotal;
                $codigoTributo = '9998';
                $nombreTributo = 'INA';
                $tipoTributo = 'FRE';
                $porcentajeIgv = '0';
            }

            $items[] = [
                'item' => $idx + 1,
                'codigo' => trim((string) ($raw['codigo'] ?? ('P' . str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT)))),
                'descripcion' => trim((string) ($raw['descripcion'] ?? '')),
                'unidad' => strtoupper(trim((string) ($raw['unidad'] ?? 'NIU'))),
                'cantidad' => $cantidad,
                'valor_unitario' => $valorUnitario,
                'precio_unitario' => $precioUnitario,
                'valor_total' => $valorTotal,
                'igv' => $igvItem,
                'total_linea' => $lineTotal,
                'tipo_afectacion_igv' => $tipoIgv,
                'codigo_tipo_tributo' => $codigoTributo,
                'nombre_tributo' => $nombreTributo,
                'tipo_tributo' => $tipoTributo,
                'porcentaje_igv' => $porcentajeIgv,
                'tipo_precio' => '01',
            ];
        }

        $totalGravadas = round($totalGravadas, 2);
        $totalExoneradas = round($totalExoneradas, 2);
        $totalInafectas = round($totalInafectas, 2);
        $totalIgv = round($totalIgv, 2);
        $total = round($totalGravadas + $totalExoneradas + $totalInafectas + $totalIgv, 2);

        return [
            'items' => $items,
            'totals' => [
                'op_gravadas' => $totalGravadas,
                'op_exoneradas' => $totalExoneradas,
                'op_inafectas' => $totalInafectas,
                'igv' => $totalIgv,
                'total' => $total,
                'total_texto' => AmountInWords::convert($total, $currency),
            ],
        ];
    }
}
