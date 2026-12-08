<?php

namespace App\Http\Controllers\Admin\Pedido;


use App\Http\Controllers\Controller;
use App\Http\Requests\Pedido\CambiarEstadoPedidoRequest;
use App\Http\Requests\Pedido\RegistrarCobroRequest;
use App\Http\Requests\Pedido\ValidarComprobanteRequest;
use App\Http\Requests\Pedido\RechazarPagoRequest;
use App\Http\Resources\Pedido\PedidoDetalleResource;
use App\Models\Pedido\MotivoRechazoPago;
use App\Models\Pedido\Pedido;
use App\Services\Pedido\PagoVerificacionService;
use App\Services\Pedido\PedidoEstadoService;
use Illuminate\Http\JsonResponse;

use App\Models\Pedido\PedidoPago;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

use App\Models\Venta\VentaCab;
use App\Services\Facturacion\FacturaEnvioService;
use Illuminate\Http\Request;
use RuntimeException;

use App\Http\Resources\Venta\VentaCabResource;

use App\Services\Venta\VentaService;

use App\Http\Requests\Pedido\ActualizarChequeRequest;
use App\Http\Requests\Pedido\ConfirmarRecepcionChequeRequest;
use App\Http\Requests\Pedido\DescartarChequeRequest;
use App\Http\Requests\Pedido\RechazarChequeRequest;
use App\Models\Configuracion\ConfiguracionTienda;
use App\Models\Pedido\PagoCheque;
use App\Models\Pedido\EstadoPedido;
use App\Services\Pedido\ChequeGestionService;

/**
 * Gestión del Pedido: detalle, verificación de pagos y cambio de estado.
 *
 * Se separa de PedidoController (la bandeja, solo lectura) porque este
 * controlador sí muta: mezclarlos obligaría a proteger el listado con el
 * permiso más restrictivo de los dos.
 *
 * El controlador no persiste nada por su cuenta: delega en
 * PagoVerificacionService y PedidoEstadoService, que son los que abren la
 * transacción (plantilla de módulos transaccionales del estándar).
 */
class PedidoGestionController extends Controller
{
    /**
     * Eager loading explícito, acorde a lo que PedidoDetalleResource lee.
     */
    private const RELACIONES = [
        'cliente.persona.contactos',
        'cliente.persona.usuario',
        'cliente.tipoCliente',
        'tipoEntrega',
        'estadoPedido',
        'estadoPago',
        'metodoPago',
        'detalles.producto.tipoIva',
        'entrega.sucursal.ciudad',
        'facturacion',
        'pagos.metodoPago',
        'pagos.estadoPago',
        'pagos.comprobante',
        'pagos.motivoRechazo',
        'pagos.usuarioVerificador.persona',
        'pagos.comprobante.usuarioValidador.persona',
        'pagos.cobro.usuario.persona',
        'pagos.cobro.metodoPago',
        'factura.fe',
        'pagos.cobro.metodoPago',
        'pagos.cheque.usuarioReceptor.persona',
        'pagos.cheque.motivoRechazo',
        'factura.fe',
        'historial.usuario.persona',
    ];

    public function __construct(
        private PagoVerificacionService $verificacion,
        private PedidoEstadoService $estados,
        private VentaService $ventas,
        private ChequeGestionService $cheques,
    ) {}

    /**
     * GET /api/admin/pedidos/{pedido}
     */
    public function show(Pedido $pedido): JsonResponse
    {
        return response()->json([
            'data' => $this->serializar($pedido),
        ]);
    }

        /**
     * GET /api/admin/pedidos/gestion/config
     *
     * Los motivos se sirven separados por ámbito: el modal del comprobante
     * no debe ofrecer «No entregado en plazo» ni el del cheque «El
     * comprobante es ilegible». Filtrarlos en Angular dejaría la regla
     * repetida en dos lugares.
     */
    public function config(): JsonResponse
    {
        $motivos = MotivoRechazoPago::activos()->orderBy('mrp_id')->get();

        $mapear = fn ($coleccion) => $coleccion
            ->map(fn (MotivoRechazoPago $m) => [
                'mrp_id'      => $m->mrp_id,
                'mrp_codigo'  => $m->mrp_codigo,
                'mrp_descri'  => $m->mrp_descri,
                'mrp_requdet' => $m->mrp_requdet,
            ])
            ->values();

        return response()->json([
            // Se mantiene la clave original: la pantalla del comprobante ya
            // la consume y no tiene por qué cambiar.
            'motivos_rechazo' => $mapear(
                $motivos->filter(fn ($m) => $m->aplicaA(MotivoRechazoPago::AMBITO_COMPROBANTE))
            ),
            'motivos_rechazo_cheque' => $mapear(
                $motivos->filter(fn ($m) => $m->aplicaA(MotivoRechazoPago::AMBITO_CHEQUE))
            ),

            'cheque' => [
                'tipos'        => PagoCheque::DESCRIPCIONES,
                'estados'      => PagoCheque::ESTADOS,
                'horas_plazo'  => PagoCheque::HORAS_PLAZO,
                // La pantalla avisa al admin qué va a pasar con el stock
                // cuando confirme la recepción.
                'stock_al_recibir' => ConfiguracionTienda::actual()->chequeDescuentaEnRecepcion(),
            ],
        ]);
    }

       /**
     * POST /api/admin/pedidos/{pedido}/pagos/{pago}/comprobante/validar
     *
     * Primer paso del ciclo: el admin da por bueno el comprobante. No
     * mueve dinero ni stock, solo habilita el cobro.
     */
    public function validarComprobante(ValidarComprobanteRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $actualizado = $this->verificacion->validarComprobante(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Comprobante validado. Ya se puede registrar el cobro.',
            'data'    => $this->serializar($actualizado),
        ]);
    }

        /**
     * PUT /api/admin/pedidos/{pedido}/pagos/{pago}/cheque
     *
     * Botón [Editar]: corrige los datos del cheque contra el papel que el
     * admin tiene en la mano. Cada corrección queda auditada.
     */
    public function actualizarCheque(ActualizarChequeRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $actualizado = $this->cheques->actualizarDatos(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Datos del cheque actualizados.',
            'data'    => $this->serializar($actualizado),
        ]);
    }

    /**
     * POST /api/admin/pedidos/{pedido}/pagos/{pago}/cheque/descartar
     *
     * Botón [Descartar cheque]: el cliente presentó uno distinto del
     * declarado, o el cheque fue rechazado y va a traer otro. Borra los
     * datos; no cancela el pedido.
     */
    public function descartarCheque(DescartarChequeRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $estabaRechazado = PagoCheque::where('pch_ppaid', $pago)->value('pch_estado') === PagoCheque::RECHAZADO;

        $actualizado = $this->cheques->descartar(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => $estabaRechazado
                ? 'Cheque descartado. El pago volvió a quedar pendiente: el cliente tiene 48 h para entregar otro cheque.'
                : 'Datos del cheque descartados. Cargá los del cheque presentado.',
            'data'    => $this->serializar($actualizado),
        ]);
    }

    /**
     * POST /api/admin/pedidos/{pedido}/pagos/{pago}/cheque/recibir
     *
     * Botón [Confirmar recepción]: el equivalente de validar el
     * comprobante, pero con efectos reales. Según la política configurada,
     * acá se descuenta el stock y el pedido pasa a Listo para
     * entrega/retiro. Un StockInsuficienteException revierte todo (409).
     */
    public function recibirCheque(ConfirmarRecepcionChequeRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $actualizado = $this->cheques->confirmarRecepcion(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Recepción del cheque confirmada.',
            'data'    => $this->serializar($actualizado),
        ]);
    }

    /**
     * POST /api/admin/pedidos/{pedido}/pagos/{pago}/cheque/rechazar
     *
     * Botón [Rechazar cheque]: sobre un cheque en espera o recibido. Si ya
     * había descontado stock, lo devuelve. El pedido sigue abierto para que
     * el cliente traiga otro cheque, salvo que sea el tercer rechazo.
     */
    public function rechazarCheque(RechazarChequeRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $actualizado = $this->cheques->rechazar(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        $cancelado = $actualizado->estadoPedido?->est_codigo === EstadoPedido::CANCELADO;

        return response()->json([
            'message' => $cancelado
                ? 'Cheque rechazado. Se alcanzó el máximo de rechazos: el pedido quedó cancelado y el stock liberado.'
                : 'Cheque rechazado. Si el cliente trae otro cheque, usá «Descartar cheque» para cargarlo.',
            'data'    => $this->serializar($actualizado),
        ]);
    }
    

        /**
     * POST /api/admin/pedidos/{pedido}/factura/generar
     *
     * Segundo paso: con los comprobantes validados, el admin emite la
     * factura y queda programada su declaración a la DNIT. Sin payload:
     * los datos fiscales salen del pedido, no del formulario.
     */
    public function generarFactura(Pedido $pedido): JsonResponse
    {
        $this->ventas->generarDesdePedido($pedido, auth('api')->user());

        return response()->json([
            'message' => 'Factura generada. Ya se puede registrar el cobro.',
            'data'    => $this->serializar($pedido->refresh()),
        ]);
    }

    /**
     * POST /api/admin/pedidos/{pedido}/pagos/{pago}/cobrar
     *
     * Registra el cobro contra la factura del pedido. Si con este cobro el
     * pedido queda totalmente pagado, el service descuenta stock y lo pasa
     * a En preparación en la misma transacción. Un
     * StockInsuficienteException revierte todo y responde 409.
     */
    public function registrarCobro(RegistrarCobroRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $actualizado = $this->verificacion->registrarCobro(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Cobro registrado correctamente.',
            'data'    => $this->serializar($actualizado),
        ]);
    }

    /**
     * POST /api/admin/pedidos/{pedido}/pagos/{pago}/rechazar
     */
    public function rechazarPago(RechazarPagoRequest $request, Pedido $pedido, int $pago): JsonResponse
    {
        $actualizado = $this->verificacion->rechazar(
            $pedido,
            $pago,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Pago rechazado. El cliente podrá subir un nuevo comprobante.',
            'data'    => $this->serializar($actualizado),
        ]);
    }

    /**
     * PATCH /api/admin/pedidos/{pedido}/estado
     */
    public function cambiarEstado(CambiarEstadoPedidoRequest $request, Pedido $pedido): JsonResponse
    {
        $pedido->load(['estadoPedido', 'estadoPago']);

        $actualizado = $this->estados->cambiar(
            $pedido,
            $request->validated()['estado'],
            auth('api')->user(),
            $request->validated()['comentario'] ?? null,
        );

        return response()->json([
            'message' => 'Estado del pedido actualizado.',
            'data'    => $this->serializar($actualizado),
        ]);
    }


        /**
     * POST /api/admin/pedidos/{pedido}/factura/reenviar
     * Body opcional: { "canal": "CORREO"|"WHATSAPP", "destino": "correo o telefono" }
     *
     * Sin canal se usa el que eligio el cliente en el checkout. Devuelve el pedido
     * completo para que la pantalla muestre el nuevo estado sin pedir el detalle.
     */
    public function reenviarFactura(Request $request, Pedido $pedido, FacturaEnvioService $envio): JsonResponse
    {
        $datos = $request->validate(
            [
                'canal'   => ['nullable', 'in:CORREO,WHATSAPP'],
                'destino' => ['nullable', 'string', 'max:100'],
            ],
            ['canal.in' => 'Canal de envío no válido.', 'destino.max' => 'El destino es demasiado largo.']
        );

        $venta = VentaCab::with('fe')->where('ven_pedid', $pedido->ped_id)->first();

        if (!$venta) {
            return response()->json(['message' => 'Este pedido todavía no tiene factura emitida.'], 404);
        }

        $pedido->loadMissing('facturacion');
        $canal = $datos['canal'] ?? $pedido->facturacion?->pfa_recibe ?? FacturaEnvioService::CANAL_CORREO;

        try {
            $destino = $envio->reenviar($venta, $canal, $datos['destino'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json([
            'message' => "Factura enviada a {$destino}.",
            'data'    => $this->serializar($pedido),
        ]);
    }
    

        /**
     * GET /api/admin/pedidos/{pedido}/factura/kude
     *
     * KuDE (PDF) de la factura del pedido, para adjuntarlo a mano en el envio
     * asistido por WhatsApp. Sale del disco privado: no hay URL publica.
     */
    public function kudeFactura(Pedido $pedido): JsonResponse|StreamedResponse
    {
        $venta = VentaCab::with('fe')->where('ven_pedid', $pedido->ped_id)->first();
        $ruta  = $venta?->fe?->vfe_pdf_ruta;
        $disco = Storage::disk('local');

        if (!$ruta || !$disco->exists($ruta)) {
            return response()->json(['message' => 'El PDF de esta factura no está disponible.'], 404);
        }

        return $disco->response($ruta, "{$venta->ven_nrodoc}.pdf", ['Content-Type' => 'application/pdf'], 'attachment');
    }


    // ---------- Auxiliares de serialización ----------

    /**
     * Recarga las relaciones y adjunta los datos que no salen del modelo
     * Pedido: las transiciones habilitadas y las métricas del cliente.
     */
    private function serializar(Pedido $pedido): array
    {
        $pedido = $pedido->fresh(self::RELACIONES);

        $recurso = new PedidoDetalleResource($pedido);
        $recurso->additional([
            'transiciones'       => $this->estados->transicionesPermitidas($pedido),
            'pedidos_anteriores' => $this->contarPedidosAnteriores($pedido),
            'cliente_desde'      => $this->clienteDesde($pedido),
        ]);

        return $recurso->resolve();
    }

    private function contarPedidosAnteriores(Pedido $pedido): int
    {
        if (!$pedido->ped_cliid) {
            return 0;
        }

        return Pedido::where('ped_cliid', $pedido->ped_cliid)
            ->where('ped_id', '!=', $pedido->ped_id)
            ->count();
    }

    /**
     * La tabla cliente no guarda fecha de alta, así que «Cliente desde»
     * se deriva del primer pedido registrado. Es el dato real disponible;
     * inventar una fecha sería peor que mostrar null.
     */
    private function clienteDesde(Pedido $pedido): ?string
    {
        if (!$pedido->ped_cliid) {
            return null;
        }

        return Pedido::where('ped_cliid', $pedido->ped_cliid)
            ->min('ped_creado')
            ? \Illuminate\Support\Carbon::parse(
                Pedido::where('ped_cliid', $pedido->ped_cliid)->min('ped_creado')
            )->format('d/m/Y')
            : null;
    }

        /**
     * GET /api/admin/pedidos/{pedido}/pagos/{pago}/comprobante
     *
     * Sirve el comprobante por la API en lugar de exponer /storage.
     * Dos razones: el comprobante bancario de un cliente no puede quedar
     * accesible por URL pública sin autenticación, y el servidor embebido
     * de PHP entrega los archivos de public/ sin pasar por el middleware
     * de CORS, lo que impide leerlos desde Angular.
     */
    public function comprobante(Pedido $pedido, int $pago): StreamedResponse
    {
        $registro = PedidoPago::where('ppa_id', $pago)
            ->where('ppa_pedid', $pedido->ped_id)
            ->firstOrFail();

        $comprobante = $registro->comprobante;

        abort_if(!$comprobante, 404, 'Este pago no tiene comprobante cargado.');

        $disco = Storage::disk('public');

        abort_if(
            !$disco->exists($comprobante->pco_archiv),
            404,
            'El archivo del comprobante ya no está disponible en el servidor.'
        );

        return $disco->response($comprobante->pco_archiv, basename($comprobante->pco_archiv));
    }

    /**
     * GET /api/admin/pedidos/{pedido}/factura
     * Factura completa (pendiente, emitida o anulada) para el botón "Ver factura".
     */
    public function factura(Pedido $pedido): JsonResponse
    {
        $venta = VentaCab::with(['sucursal', 'caja', 'pedido', 'detalle', 'fe'])
            ->where('ven_pedid', $pedido->ped_id)
            ->orderByDesc('ven_id')
            ->first();

        if (!$venta) {
            return response()->json(['message' => 'Este pedido todavía no tiene factura asociada.'], 404);
        }

        return response()->json(['data' => new VentaCabResource($venta)]);
    }

}