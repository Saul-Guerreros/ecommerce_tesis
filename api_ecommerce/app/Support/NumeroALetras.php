<?php

namespace App\Support;

/**
 * Importe en letras para guaraníes, con el mismo estilo del KuDE:
 * 121000 -> "CIENTO VEINTE Y UN MIL GUARANÍES".
 */
class NumeroALetras
{
    private const UNIDADES = [
        '', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
    ];

    private const DECENAS = [
        2 => 'VEINTE', 3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA',
        6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA',
    ];

    private const CENTENAS = [
        1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS',
        5 => 'QUINIENTOS', 6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS',
    ];

    public static function guaranies(int $monto): string
    {
        $monto = abs($monto);

        return self::convertir($monto) . ($monto === 1 ? ' GUARANÍ' : ' GUARANÍES');
    }

    private static function convertir(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }

        $millones = intdiv($n, 1_000_000);
        $miles    = intdiv($n % 1_000_000, 1000);
        $resto    = $n % 1000;

        $partes = [];

        if ($millones > 0) {
            $partes[] = $millones === 1 ? 'UN MILLÓN' : self::convertir($millones) . ' MILLONES';
        }

        if ($miles > 0) {
            $partes[] = $miles === 1 ? 'MIL' : self::menorDeMil($miles) . ' MIL';
        }

        if ($resto > 0) {
            $partes[] = self::menorDeMil($resto);
        }

        return implode(' ', $partes);
    }

    private static function menorDeMil(int $n): string
    {
        if ($n === 100) {
            return 'CIEN';
        }

        $texto = [];

        $centena = intdiv($n, 100);
        $resto   = $n % 100;

        if ($centena > 0) {
            $texto[] = self::CENTENAS[$centena];
        }

        if ($resto > 0 && $resto < 20) {
            $texto[] = self::UNIDADES[$resto];
        } elseif ($resto >= 20) {
            $decena = intdiv($resto, 10);
            $unidad = $resto % 10;

            $texto[] = self::DECENAS[$decena] . ($unidad > 0 ? ' Y ' . self::UNIDADES[$unidad] : '');
        }

        return implode(' ', $texto);
    }
}