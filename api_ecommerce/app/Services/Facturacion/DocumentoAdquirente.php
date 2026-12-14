<?php

namespace App\Services\Facturacion;

use App\Exceptions\EmisionFacturaException;

/**
 * Documento NO RUC del adquirente, en el formato de cliente{tipo, documento}
 * de la API de facturación. Lo usan la factura (pedido y servicio) y la nota
 * de crédito, que declaran al mismo adquirente.
 *
 *   ven_tipdoc NULL o 'CI' -> tipo 'CI', sólo dígitos (guía 6.7).
 *   ven_tipdoc 'PAS'       -> tipo config('facturacion.tipo_pasaporte'),
 *                             alfanumérico en mayúsculas. SIFEN lo declara
 *                             como pasaporte (iTipIDRec = 2).
 */
final class DocumentoAdquirente
{
    public const CI  = 'CI';
    public const PAS = 'PAS';

    /** @return array{tipo: string, documento: string} */
    public static function paraApi(?string $tipdoc, ?string $documento, string $referencia): array
    {
        if ($tipdoc === self::PAS) {
            $pasaporte = self::normalizarPasaporte((string) $documento);

            if (strlen($pasaporte) < 4) {
                throw new EmisionFacturaException(
                    "{$referencia} no tiene un número de pasaporte válido para identificar al adquirente."
                );
            }

            return [
                'tipo'      => (string) config('facturacion.tipo_pasaporte', 'PASAPORTE'),
                'documento' => $pasaporte,
            ];
        }

        $cedula = preg_replace('/\D/', '', (string) $documento);

        if ($cedula === '') {
            throw new EmisionFacturaException("{$referencia} no tiene un número de cédula válido.");
        }

        return ['tipo' => self::CI, 'documento' => $cedula];
    }

    /** Sin puntos, guiones ni espacios, en mayúsculas: "ab-123 456" -> "AB123456". */
    public static function normalizarPasaporte(string $documento): string
    {
        return mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $documento));
    }
}
