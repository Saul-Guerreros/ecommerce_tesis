<?php

namespace App\Services\Venta;

use App\Mail\ReciboCuotasMail;
use App\Models\Venta\Caja;
use App\Models\Venta\Recibo;
use App\Models\Venta\VentaCab;
use App\Services\Credito\ComposicionCuotaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use App\Support\NumeroALetras;

/**
 * PDF del recibo y su envío al cliente.
 *
 * Mismo criterio que FacturaEnvioService:
 *   - Envío síncrono: quien aprieta el botón necesita saber si salió.
 *   - Un reenvío fallido NO pisa el resultado anterior.
 *   - El envío automático al emitir nunca deshace el recibo: si falla,
 *     queda registrado y el admin puede usar [Reenviar recibo].
 */
class ReciboEnvioService
{
    public const CANAL_CORREO   = 'CORREO';
    public const CANAL_WHATSAPP = 'WHATSAPP';

    private const RELACIONES = [
        'factura.cliente.persona',
        'factura.cuotas',
        'factura.pedido.solicitudCredito.detalles',
        'detalle.cuota',
        'metodoPago',
        'declaracion.medios.metodoPago',
    ];

    public function __construct(private ComposicionCuotaService $composicion)
    {
    }

    // ---------- PDF ----------

        public function pdf(Recibo $recibo): string
    {
        $this->validarDeCuotas($recibo);

        $recibo = $this->cargar($recibo);
        $f      = $recibo->factura;
        $cuotas = $f->cuotas->sortBy('cco_nrocuo')->values();
        $total  = $cuotas->count();

        return Pdf::loadView('pdf.recibo.recibo', [
            'recibo'  => $recibo,
            'factura' => $f,
            'emisor'  => [
                'razon'     => $f->ven_emp_razon,
                'ruc'       => $f->ven_emp_ruc,
                'direccion' => config('tienda.direccion'),
                'ciudad'    => config('tienda.ciudad'),
                'telefono'  => config('tienda.telefono'),
                'correo'    => config('tienda.correo'),
                'actividad' => config('tienda.actividad'),
                'sucursal'  => config('tienda.sucursal'),
            ],
            'logo'          => $this->logo(),
            'cliente'       => $this->nombreCliente($f),
            'documento'     => $this->documentoCliente($f),
            'correoCliente' => $f->ven_email,
            'fechaFactura'  => $cuotas->first()?->cco_femisi,
            'totalFactura'  => round((float) $cuotas->sum('cco_monto'), 2),
            'totalCuotas'   => $total,
            'conceptos'     => $this->conceptos($recibo, $total),
            'cronograma'    => $this->cronograma($recibo, $cuotas),
            'medios'        => $this->medios($recibo),
            'progreso'      => $this->progreso($recibo, $cuotas, $total),
            'totalLetras'   => NumeroALetras::guaranies((int) round((float) $recibo->rec_monto)),
        ])->setPaper('a4')->output();
    }

        /** Logo embebido en base64: dompdf no necesita acceder a ninguna URL. */
    private function logo(): ?string
    {
        $ruta = public_path((string) config('tienda.logo', 'img/logo-tienda.png'));

        if (!is_file($ruta)) {
            return null;
        }

        $mime = mime_content_type($ruta) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($ruta));
    }

    /**
     * Todas las cuotas del plan, marcando el papel de este recibo en cada
     * una. Es histórico: el recibo de la cuota 1 sigue diciendo que la 2
     * está pendiente aunque se pague después.
     *
     * @return array<int, array{numero: int, vence: string, monto: float, estado: string, actual: bool}>
     */
    private function cronograma(Recibo $recibo, Collection $cuotas): array
    {
        $enRecibo = $recibo->detalle->map(fn ($l) => (int) ($l->cuota?->cco_nrocuo ?? 0));
        $primera  = (int) $enRecibo->min();
        $ultima   = (int) $enRecibo->max();

        return $cuotas->map(function ($c) use ($primera, $ultima) {
            $n = (int) $c->cco_nrocuo;

            return [
                'numero' => $n,
                'vence'  => $c->cco_vencim?->format('d/m/Y') ?? '—',
                'monto'  => (float) $c->cco_monto,
                'estado' => $n < $primera
                    ? 'Pagada anteriormente'
                    : ($n <= $ultima ? 'Cubierta por este recibo' : 'Pendiente'),
                'actual' => $n >= $primera && $n <= $ultima,
            ];
        })->values()->all();
    }

    public function nombreArchivo(Recibo $recibo): string
    {
        return 'Recibo_' . preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) $recibo->rec_numero) . '.pdf';
    }

    /**
     * Una fila por producto de cada cuota que cubre el recibo, con el mismo
     * desglose que ve el cliente en Mis Cuotas. Si no se puede reconstruir,
     * queda la composición en texto.
     *
     * @return array<int, array{concepto: string, vence: string, monto: float}>
     */
    private function conceptos(Recibo $recibo, int $total): array
    {
        $desglose = $this->composicion->porCuota($recibo->factura->solicitudCreditoOrigen());
        $filas    = [];

        foreach ($recibo->detalle->sortBy(fn ($l) => $l->cuota?->cco_nrocuo) as $linea) {
            $cuota = $linea->cuota;

            if (!$cuota) {
                continue;
            }

            $n     = (int) $cuota->cco_nrocuo;
            $vence = $cuota->cco_vencim?->format('d/m/Y') ?? '—';
            $items = $desglose[$n] ?? [];

            if (count($items) > 0) {
                foreach ($items as $it) {
                    $cantidad = (int) data_get($it, 'cantidad', 1);

                    $filas[] = [
                        'concepto' => data_get($it, 'descripcion')
                            . ($cantidad > 1 ? " (x{$cantidad})" : '')
                            . " (cuota {$n}/{$total})",
                        'vence' => $vence,
                        'monto' => (float) data_get($it, 'importe', 0),
                    ];
                }

                continue;
            }

            $filas[] = [
                'concepto' => trim(($cuota->cco_compos ? $cuota->cco_compos . ' ' : '') . "(cuota {$n}/{$total})"),
                'vence'    => $vence,
                'monto'    => (float) $linea->rdt_monto,
            ];
        }

        return $filas;
    }

    /**
     * Cómo se pagó.
     *   - Emitido: lo que DECLARÓ el cliente (el cobro todavía no existe).
     *   - Cobrado con pago dividido: los medios declarados, que son los que
     *     reparten el monto.
     *   - Cobrado con un solo medio: el que asentó el admin.
     *   - Emitido en mostrador: no hay nada que mostrar todavía.
     *
     * @return array<int, array{medio: string, entro: string, operacion: string, monto: float}>
     */
    private function medios(Recibo $recibo): array
    {
        $declarados = $recibo->declaracion ? $recibo->declaracion->medios : collect();

        if ($declarados->isNotEmpty() && ($recibo->estaEmitido() || $declarados->count() > 1)) {
            return $declarados->sortBy('cpm_orden')->map(fn ($m) => [
                'medio' => ($m->metodoPago?->mpa_descri ?? '—')
                    . ($m->cpm_banco ? " · {$m->cpm_banco}" : ''),
                'entro'     => $this->cajaDeEntrada($recibo, $m->metodoPago?->mpa_codigo),
                'operacion' => $m->cpm_nrotrx ?: '—',
                'monto'     => (float) $m->cpm_monto,
            ])->values()->all();
        }

        if ($recibo->estaActivo()) {
            return [[
                'medio' => ($recibo->metodoPago?->mpa_descri ?? '—')
                    . ($recibo->rec_banco ? " · {$recibo->rec_banco}" : ''),
                'entro'     => $this->cajaDeEntrada($recibo, $recibo->metodoPago?->mpa_codigo),
                'operacion' => $recibo->rec_nrotrx ?: '—',
                'monto'     => (float) $recibo->rec_monto,
            ]];
        }

        return [];
    }

    /**
     * A qué caja entró el pago.
     *
     * Con la gestión de caja, el recibo guarda su turno (rec_apeid) y la
     * caja dice si es física o virtual. Los recibos anteriores a la caja no
     * tienen turno: para ellos se mantiene la deducción por origen (lo
     * declarado en la web entra a la caja virtual; lo cobrado en el
     * mostrador y el cheque, a la presencial).
     */
    private function cajaDeEntrada(Recibo $recibo, ?string $codigoMetodo): string
    {
        $tipo = $recibo->rec_apeid ? $recibo->apertura?->caja?->caj_tipo : null;

        if ($tipo !== null) {
            return $tipo === Caja::TIPO_VIRTUAL ? 'Caja virtual' : 'Caja presencial';
        }

        $esCheque = strtoupper((string) $codigoMetodo) === 'CHEQUE';

        return ($recibo->rec_cpaid !== null && !$esCheque)
            ? 'Caja virtual'
            : 'Caja presencial';
    }

    /**
     * Progreso AL MOMENTO de este recibo. Las cuotas se cobran en orden
     * consecutivo, así que "pagadas" son todas hasta la última que cubre
     * este recibo. Así el recibo de la cuota 1 sigue diciendo "van 1 de 2"
     * aunque la cuota 2 se pague después.
     *
     * @return array{pagadas: int, total: int, quedan: float, proxima: ?array{numero: int, vence: ?string}}|null
     */
    private function progreso(Recibo $recibo, Collection $cuotas, int $total): ?array
    {
        if ($recibo->estaAnulado() || $recibo->detalle->isEmpty()) {
            return null;
        }

        $ultima = (int) $recibo->detalle
            ->map(fn ($l) => (int) ($l->cuota?->cco_nrocuo ?? 0))
            ->max();

        $resto   = $cuotas->filter(fn ($c) => (int) $c->cco_nrocuo > $ultima)->values();
        $proxima = $resto->first();

        return [
            'pagadas' => $cuotas->filter(fn ($c) => (int) $c->cco_nrocuo <= $ultima)->count(),
            'total'   => $total,
            'quedan'  => round((float) $resto->sum('cco_monto'), 2),
            'proxima' => $proxima
                ? [
                    'numero' => (int) $proxima->cco_nrocuo,
                    'vence'  => $proxima->cco_vencim?->format('d/m/Y'),
                ]
                : null,
        ];
    }

    // ---------- Envío ----------

    /**
     * Reenvío manual desde el panel.
     *
     * @return string destino al que se envió
     *
     * @throws ValidationException si el recibo, el canal o el destino no permiten enviar
     * @throws RuntimeException    si el correo no salió
     */
    public function reenviar(Recibo $recibo, string $canal, ?string $destino = null): string
    {
        $this->validarEnviable($recibo);

        return match ($canal) {
            self::CANAL_CORREO   => $this->porCorreo($recibo, $destino, true),
            self::CANAL_WHATSAPP => throw ValidationException::withMessages([
                'canal' => 'El envío por WhatsApp es asistido: se hace desde el panel (descargar el PDF y abrir WhatsApp).',
            ]),
            default => throw ValidationException::withMessages([
                'canal' => 'Canal de envío no válido.',
            ]),
        };
    }

    /**
     * Envío automático al emitir. No lanza: devuelve el resultado.
     *
     * @return array{enviado: bool, detalle: string}
     */
    public function enviarAlGenerar(Recibo $recibo, ?string $destino): array
    {
        try {
            $enviado = $this->porCorreo($recibo, $destino, false);

            return ['enviado' => true, 'detalle' => $enviado];
        } catch (ValidationException $e) {
            $mensaje = (string) collect($e->errors())->flatten()->first();
        } catch (RuntimeException $e) {
            $mensaje = $e->getMessage();
        } catch (Throwable $e) {
            Log::warning('Fallo inesperado al enviar el recibo', [
                'recibo' => $recibo->rec_id,
                'error'  => $e->getMessage(),
            ]);
            $mensaje = 'No se pudo enviar el correo del recibo.';
        }

        $this->registrar($recibo, false, $mensaje);

        return ['enviado' => false, 'detalle' => $mensaje];
    }

    private function porCorreo(Recibo $recibo, ?string $correo, bool $manual): string
    {
        $recibo  = $this->cargar($recibo);
        $f       = $recibo->factura;
        $destino = trim((string) ($correo ?: $f->ven_email));

        if ($destino === '') {
            throw ValidationException::withMessages([
                'destino' => 'El cliente no tiene un correo cargado: indicá uno con «Reenviar recibo».',
            ]);
        }

        if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'destino' => 'Indicá un correo válido para enviar el recibo.',
            ]);
        }

        $numeros = $recibo->detalle
            ->map(fn ($l) => (int) ($l->cuota?->cco_nrocuo ?? 0))
            ->sort()->values();

        $textoCuotas = $numeros->count() === 1
            ? "la cuota N° {$numeros->first()}"
            : 'las cuotas N° ' . $numeros->implode(', ');

        try {
            Mail::to($destino)->send(new ReciboCuotasMail(
                numero:        (string) $recibo->rec_numero,
                empresa:       (string) $f->ven_emp_razon,
                nombre:        $this->nombreCliente($f),
                factura:       (string) $f->ven_nrodoc,
                cuotas:        $textoCuotas,
                monto:         (float) $recibo->rec_monto,
                pdf:           $this->pdf($recibo),
                nombreArchivo: $this->nombreArchivo($recibo),
            ));
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el recibo por correo', [
                'recibo' => $recibo->rec_id,
                'error'  => $e->getMessage(),
            ]);

            throw new RuntimeException(
                'No se pudo enviar el correo. Revise la configuración de correo del servidor e intente de nuevo.'
            );
        }

        $this->registrar($recibo, true, $manual ? "{$destino} (reenvío manual)" : $destino);

        return $destino;
    }

    // ---------- Internos ----------

    private function registrar(Recibo $recibo, bool $enviado, string $detalle): void
    {
        $recibo->update([
            'rec_correo_enviado' => $enviado,
            'rec_correo_detalle' => mb_substr($detalle, 0, 255),
            'rec_correo_fecha'   => now(),
        ]);
    }

    private function cargar(Recibo $recibo): Recibo
    {
        return Recibo::with(self::RELACIONES)->findOrFail($recibo->rec_id);
    }

    private function validarDeCuotas(Recibo $recibo): void
    {
        if (!$recibo->esDeCuotas()) {
            throw ValidationException::withMessages([
                'recibo' => 'Este cobro no tiene recibo para entregar al cliente.',
            ]);
        }
    }

    private function validarEnviable(Recibo $recibo): void
    {
        $this->validarDeCuotas($recibo);

        if ($recibo->estaAnulado()) {
            throw ValidationException::withMessages([
                'recibo' => 'El recibo está anulado: no se envía.',
            ]);
        }
    }

    private function nombreCliente(VentaCab $f): ?string
    {
        if ($f->ven_razonsocial) {
            return $f->ven_razonsocial;
        }

        $p = $f->cliente?->persona;

        if (!$p) {
            return null;
        }

        $nombre = trim(implode(' ', array_filter([
            $p->per_nombr1, $p->per_nombr2, $p->per_apell1, $p->per_apell2,
        ])));

        return $nombre !== '' ? $nombre : null;
    }

    private function documentoCliente(VentaCab $f): ?string
    {
        return $f->cliente?->cli_ruc ?: $f->cliente?->persona?->per_cedula;
    }
}