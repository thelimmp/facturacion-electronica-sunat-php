<?php

declare(strict_types=1);

namespace SunatCpe;

final class Validator
{
    public static function isValidDocumentFilename(string $name): bool
    {
        return preg_match('/^\d{11}-(01|03)-[FB][A-Z0-9]{3}-\d{1,8}$/', $name) === 1;
    }

    public static function validateInvoiceInput(array $input, ?float $expectedTotal = null): array
    {
        $errors = [];

        $tipo = (string) ($input['comprobante_tipo'] ?? '');
        if (!in_array($tipo, ['01', '03'], true)) {
            $errors[] = 'Tipo de comprobante inválido (solo 01 Factura o 03 Boleta).';
        }

        $serie = strtoupper(trim((string) ($input['comprobante_serie'] ?? '')));
        if ($tipo === '01' && preg_match('/^F[A-Z0-9]{3}$/', $serie) !== 1) {
            $errors[] = 'Una Factura (01) requiere una serie con formato F001–F999.';
        } elseif ($tipo === '03' && preg_match('/^B[A-Z0-9]{3}$/', $serie) !== 1) {
            $errors[] = 'Una Boleta (03) requiere una serie con formato B001–B999.';
        }

        $correlativoRaw = (string) ($input['comprobante_correlativo'] ?? '');
        if (preg_match('/^\d{1,8}$/', $correlativoRaw) !== 1 || (int) $correlativoRaw < 1) {
            $errors[] = 'El correlativo debe ser un entero positivo (1 a 99999999).';
        }
        $correlativo = (string) max(1, (int) $correlativoRaw);

        $fecha = trim((string) ($input['comprobante_fecha'] ?? date('Y-m-d')));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            $errors[] = 'Fecha de emisión inválida (use YYYY-MM-DD).';
        }

        $moneda = strtoupper(trim((string) ($input['comprobante_moneda'] ?? 'PEN')));
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $errors[] = 'Moneda inválida (use PEN o USD).';
        }

        $formaPago = trim((string) ($input['comprobante_forma_pago'] ?? 'Contado'));
        if (!in_array($formaPago, ['Contado', 'Credito'], true)) {
            $errors[] = 'Forma de pago inválida (use Contado o Credito).';
        }

        $cliTipo = trim((string) ($input['cliente_tipodoc'] ?? ''));
        $cliDoc = trim((string) ($input['cliente_nrodoc'] ?? ''));
        $cliRazon = trim((string) ($input['cliente_razon'] ?? ''));
        $cliDir = trim((string) ($input['cliente_direccion'] ?? 'LIMA - PERÚ'));

        if ($tipo === '01') {
            if ($cliTipo !== '6' || preg_match('/^\d{11}$/', $cliDoc) !== 1) {
                $errors[] = 'Para Factura (01) el cliente debe identificarse con RUC (11 dígitos).';
            }
        } else {
            if ($cliTipo === '1' && preg_match('/^\d{8}$/', $cliDoc) !== 1) {
                $errors[] = 'El DNI debe contener exactamente 8 dígitos.';
            } elseif ($cliTipo === '6' && preg_match('/^\d{11}$/', $cliDoc) !== 1) {
                $errors[] = 'El RUC debe contener exactamente 11 dígitos.';
            } elseif (!in_array($cliTipo, ['0', '1', '4', '6'], true)) {
                $errors[] = 'Tipo de documento del cliente no soportado.';
            } elseif ($cliDoc === '' && $cliTipo !== '0') {
                $errors[] = 'Número de documento del cliente requerido.';
            }
            if ($cliTipo === '0' && $cliDoc === '') {
                $cliDoc = '00000000';
            }
        }

        if ($cliRazon === '') {
            $errors[] = 'La razón social o nombre del cliente es requerido.';
        }

        $rawItems = $input['items'] ?? [];
        if (!is_array($rawItems) || count($rawItems) === 0) {
            $errors[] = 'Debe incluir al menos un ítem o producto.';
        }

        $cleanItems = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $i => $item) {
                $desc = trim((string) ($item['descripcion'] ?? ''));
                $cant = (float) ($item['cantidad'] ?? 0);
                $precio = (float) ($item['precio'] ?? -1);
                $tipoIgv = (string) ($item['tipo_igv'] ?? '10');
                $unidad = strtoupper(trim((string) ($item['unidad'] ?? 'NIU')));
                $codigo = trim((string) ($item['codigo'] ?? ('P' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT))));

                if ($desc === '') {
                    $errors[] = 'Ítem #' . ($i + 1) . ': descripción requerida.';
                }
                if ($cant <= 0) {
                    $errors[] = 'Ítem #' . ($i + 1) . ': la cantidad debe ser mayor a 0.';
                }
                if ($precio < 0) {
                    $errors[] = 'Ítem #' . ($i + 1) . ': el precio no puede ser negativo.';
                }
                if (!in_array($tipoIgv, ['10', '20', '30'], true)) {
                    $errors[] = 'Ítem #' . ($i + 1) . ': tipo de afectación IGV inválido.';
                }

                $cleanItems[] = [
                    'codigo' => $codigo,
                    'descripcion' => $desc,
                    'unidad' => $unidad !== '' ? $unidad : 'NIU',
                    'cantidad' => $cant,
                    'precio' => $precio,
                    'tipo_igv' => $tipoIgv,
                ];
            }
        }

        $cuotas = [];
        if ($tipo === '01' && $formaPago === 'Credito') {
            $rawCuotas = $input['cuotas'] ?? [];
            if (!is_array($rawCuotas) || count($rawCuotas) === 0) {
                $errors[] = 'Una Factura a Crédito requiere al menos una cuota.';
            } else {
                $sumCuotas = 0.0;
                foreach ($rawCuotas as $idx => $c) {
                    $monto = round((float) ($c['monto'] ?? 0), 2);
                    $fechaCuota = trim((string) ($c['fecha'] ?? ''));
                    if ($monto <= 0) {
                        $errors[] = 'Cuota #' . ($idx + 1) . ': el monto debe ser mayor a 0.';
                    }
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaCuota) !== 1) {
                        $errors[] = 'Cuota #' . ($idx + 1) . ': fecha de vencimiento inválida.';
                    }
                    $sumCuotas += $monto;
                    $cuotas[] = [
                        'cuota' => 'Cuota' . str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT),
                        'monto' => $monto,
                        'fecha' => $fechaCuota,
                    ];
                }
                $refTotal = $expectedTotal;
                if ($refTotal === null && count($errors) === 0) {
                    $calc = Calculator::calculateInvoice($cleanItems, $moneda);
                    $refTotal = $calc['totals']['total'];
                }
                if ($refTotal !== null && abs($sumCuotas - $refTotal) > 0.02) {
                    $errors[] = sprintf(
                        'La suma de cuotas (%.2f) debe coincidir con el total del comprobante (%.2f).',
                        $sumCuotas,
                        $refTotal
                    );
                }
            }
        }

        $modo = strtolower(trim((string) ($input['modo_envio'] ?? 'simulado')));
        if (!in_array($modo, ['simulado', 'beta'], true)) {
            $modo = 'simulado';
        }

        return [
            'errors' => $errors,
            'data' => [
                'modo_envio' => $modo,
                'cliente' => [
                    'tipodoc' => $cliTipo,
                    'nrodoc' => $cliDoc,
                    'razon_social' => $cliRazon,
                    'direccion' => $cliDir !== '' ? $cliDir : 'PERÚ',
                    'pais' => 'PE',
                ],
                'comprobante' => [
                    'tipodoc' => $tipo,
                    'serie' => $serie,
                    'correlativo' => $correlativo,
                    'fecha_emision' => $fecha,
                    'fecha_vencimiento' => $fecha,
                    'moneda' => $moneda,
                    'forma_pago' => $formaPago,
                ],
                'items' => $cleanItems,
                'cuotas' => $cuotas,
            ],
        ];
    }
}
