<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recibo {{ $recibo->rec_numero }}</title>
    <style>
        @page { margin: 26px 30px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #111; }

        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }

        .marco td { border: 1px solid #111; padding: 7px 9px; }
        .marco .logo { width: 92px; border-right: none; text-align: center; }
        .marco .emisor { border-left: none; line-height: 1.55; }
        .marco .nombre { font-size: 15px; font-weight: bold; }
        .marco .fiscal { width: 31%; line-height: 1.55; }
        .marco .titulo { font-size: 14px; font-weight: bold; margin-top: 6px; }
        .marco .numero { font-size: 13px; font-weight: bold; margin-top: 3px; }

        .banda { background: #1e7fd6; color: #fff; font-size: 13px; font-weight: bold;
                 padding: 5px 9px; border: 1px solid #1e7fd6; margin-top: 4px; }

        .ficha { width: 100%; }
        .ficha > tbody > tr > td { border: 1px solid #111; padding: 8px 10px; }
        .ficha .fila td { border: none; padding: 3px 0; line-height: 1.45; }
        .ficha .rotulo { width: 24%; font-weight: bold; color: #333; }
        .ficha .importe { font-size: 13px; font-weight: bold; }

        .grilla th { background: #e8f1fb; border: 1px solid #111; padding: 5px 7px; text-align: left;
                     font-size: 8.5px; text-transform: uppercase; }
        .grilla td { border: 1px solid #111; padding: 5px 7px; }
        .grilla .num { text-align: right; }
        .grilla tr.actual td { background: #f4f9ff; font-weight: bold; }

        .subtitulo { background: #e8f1fb; border: 1px solid #111; border-bottom: none;
                     padding: 5px 7px; font-weight: bold; margin-top: 8px; }

        .totales td { border: 1px solid #111; padding: 6px 9px; font-weight: bold; }
        .totales .gran { font-size: 12px; text-align: right; }
        .letras { background: #e8f1fb; }

        .progreso td { border: 1px solid #111; padding: 7px 9px; text-align: center; }

        .aviso td { border: 1px solid #111; padding: 7px 9px; font-size: 8.3px; line-height: 1.5; }

        .anulado { color: #b00020; font-size: 20px; font-weight: bold; text-align: center; margin: 2px 0 6px; }
    </style>
</head>
<body>

{{-- ====== Encabezado: logo, datos de la tienda y número ====== --}}
<table class="marco">
    <tr>
        <td class="logo">
            @if ($logo)<img src="{{ $logo }}" style="width: 80px;" alt="">@endif
        </td>
        <td class="emisor">
            <div class="nombre">{{ $emisor['razon'] }}</div>
            @if ($emisor['direccion'])<div>Dirección: {{ $emisor['direccion'] }}</div>@endif
            @if ($emisor['ciudad'])<div>Ciudad: {{ $emisor['ciudad'] }}</div>@endif
            @if ($emisor['telefono'])<div>Tel: {{ $emisor['telefono'] }}</div>@endif
            @if ($emisor['correo'])<div>Correo: {{ $emisor['correo'] }}</div>@endif
            @if ($emisor['actividad'])<div>Actividad: {{ $emisor['actividad'] }}</div>@endif
            @if ($emisor['sucursal'])<div>Sucursal: {{ $emisor['sucursal'] }}</div>@endif
        </td>
        <td class="fiscal">
            @if ($emisor['ruc'])<div>RUC: {{ $emisor['ruc'] }}</div>@endif
            <div class="titulo">Recibo de Pago</div>
            <div class="numero">N°: {{ $recibo->rec_numero }}</div>
        </td>
    </tr>
</table>

<div class="banda">RECIBO DE PAGO DE CUOTAS</div>

@if ($recibo->estaAnulado())
    <div class="anulado">RECIBO ANULADO</div>
@endif

{{-- ====== Datos del cliente y de la operación ====== --}}
<table class="ficha">
    <tr>
        <td>
            <table class="fila" style="width: 100%;">
                <tr class="fila">
                    <td class="rotulo">Fecha y hora de emisión:</td>
                    <td>{{ $recibo->rec_creado?->format('d/m/Y H:i:s') }}</td>
                </tr>
                <tr class="fila">
                    <td class="rotulo">Recibimos de:</td>
                    <td>
                        {{ $cliente ?? '—' }}@if ($documento) (CI/RUC {{ $documento }})@endif
                    </td>
                </tr>
                @if ($correoCliente)
                    <tr class="fila">
                        <td class="rotulo">Correo:</td>
                        <td>{{ $correoCliente }}</td>
                    </tr>
                @endif
                <tr class="fila">
                    <td class="rotulo">La suma de:</td>
                    <td class="importe">Gs. {{ number_format((float) $recibo->rec_monto, 0, ',', '.') }}</td>
                </tr>
                <tr class="fila">
                    <td class="rotulo">A cuenta de:</td>
                    <td>
                        La factura a crédito {{ $factura->ven_nrodoc }}
                        @if ($fechaFactura) del {{ $fechaFactura->format('d/m/Y') }}@endif,
                        por Gs. {{ number_format($totalFactura, 0, ',', '.') }}.
                    </td>
                </tr>
                <tr class="fila">
                    <td class="rotulo">Cond. de venta:</td>
                    <td>Crédito · Cuotas: {{ $totalCuotas }} · Moneda: PYG</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- ====== Concepto ====== --}}
<table class="grilla" style="margin-top: 4px;">
    <thead>
        <tr>
            <th>Descripción</th>
            <th style="width: 90px;">Vence</th>
            <th class="num" style="width: 95px;">Monto</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($conceptos as $c)
            <tr>
                <td>{{ $c['concepto'] }}</td>
                <td>{{ $c['vence'] }}</td>
                <td class="num">{{ number_format($c['monto'], 0, ',', '.') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totales">
    <tr>
        <td>TOTAL PAGADO:</td>
        <td class="gran">{{ number_format((float) $recibo->rec_monto, 0, ',', '.') }}</td>
    </tr>
    <tr class="letras">
        <td colspan="2">TOTAL EN LETRAS: {{ $totalLetras }}</td>
    </tr>
</table>

{{-- ====== Cronograma del plan ====== --}}
<div class="subtitulo">CRONOGRAMA DE CUOTAS</div>
<table class="grilla">
    <tbody>
        @foreach ($cronograma as $q)
            <tr class="{{ $q['actual'] ? 'actual' : '' }}">
                <td>Cuota {{ $q['numero'] }}: {{ $q['vence'] }} · PYG {{ number_format($q['monto'], 0, ',', '.') }}</td>
                <td style="width: 150px;">{{ $q['estado'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- ====== Cómo se pagó ====== --}}
@if (count($medios) > 0)
    <div class="subtitulo">
        {{ $recibo->estaEmitido() ? 'CÓMO SE PAGÓ (DECLARADO POR EL CLIENTE)' : 'CÓMO SE PAGÓ' }}
    </div>
    <table class="grilla">
        <thead>
            <tr>
                <th>Medio</th><th>Entró a</th><th>N° de operación</th><th class="num">Monto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($medios as $m)
                <tr>
                    <td>{{ $m['medio'] }}</td>
                    <td>{{ $m['entro'] }}</td>
                    <td>{{ $m['operacion'] }}</td>
                    <td class="num">{{ number_format($m['monto'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- ====== Progreso del pago ====== --}}
@if ($progreso)
    <table class="progreso" style="margin-top: 8px;">
        <tr>
            <td>
                @if ($progreso['proxima'])
                    <strong>Con este pago van {{ $progreso['pagadas'] }} de {{ $progreso['total'] }} cuotas pagadas.</strong>
                    Quedan Gs. {{ number_format($progreso['quedan'], 0, ',', '.') }}: la próxima es la cuota
                    {{ $progreso['proxima']['numero'] }}/{{ $progreso['total'] }}, que vence el
                    <strong>{{ $progreso['proxima']['vence'] }}</strong>.
                @else
                    <strong>Con este pago se completan las {{ $progreso['total'] }} cuotas: la deuda queda cancelada.</strong>
                @endif
            </td>
        </tr>
    </table>
@endif

{{-- ====== Aviso ====== --}}
<table class="aviso" style="margin-top: 8px;">
    <tr>
        <td>
            Constancia de pago a cuenta. El comprobante válido es la factura a crédito
            {{ $factura->ven_nrodoc }}, emitida con sus cuotas correspondientes.
        </td>
    </tr>
</table>

</body>
</html>