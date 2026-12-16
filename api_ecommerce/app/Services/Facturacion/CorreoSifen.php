<?php

namespace App\Services\Facturacion;

/**
 * Formato de correo que acepta el SIFEN: letras, números, punto, guion y
 * guion bajo antes de la @ (no admite "+", tildes ni otros símbolos).
 *
 * El correo del receptor es opcional en el documento electrónico: si no
 * cumple, se OMITE en lugar de hacer rechazar la factura o la nota de
 * crédito. Única regla para todos los payloads (factura de pedido, factura
 * de servicio y nota de crédito).
 */
final class CorreoSifen
{
    private const PATRON = '/^[A-Za-z0-9._-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/';

    public static function valido(?string $correo): bool
    {
        $correo = trim((string) $correo);

        return $correo !== ''
            && filter_var($correo, FILTER_VALIDATE_EMAIL) !== false
            && preg_match(self::PATRON, $correo) === 1;
    }
}
