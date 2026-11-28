<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #222; font-size: 14px;">
    <p>Hola{{ $nombre ? ' ' . $nombre : '' }},</p>

    <p>
        Te adjuntamos el <strong>recibo N° {{ $numero }}</strong> correspondiente al pago de
        {{ $cuotas }} de tu factura a crédito <strong>{{ $factura }}</strong>,
        por un total de <strong>Gs. {{ number_format($monto, 0, ',', '.') }}</strong>.
    </p>

    <p>Guardá este comprobante como constancia de tu pago.</p>

    <p style="color: #666;">{{ $empresa }}</p>
</body>
</html>