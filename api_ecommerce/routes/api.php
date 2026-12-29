<?php

use App\Http\Controllers\Admin\AtributoController;
use App\Http\Controllers\Admin\product\categorieController;
use App\Http\Controllers\Admin\SliderController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Admin\product\EspecificacionProductoController;
use App\Http\Controllers\Admin\Cupone\CuponeController;
use App\Http\Controllers\Admin\Discount\DiscountController;
use App\Http\Controllers\Api\PublicacionWebController;
use App\Http\Controllers\Api\VitrinaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Api\UsuarioController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\Configuracion\EmpresaController;
use App\Http\Controllers\Admin\Configuracion\DepartamentoController;
use App\Http\Controllers\Admin\Configuracion\CiudadController;
use App\Http\Controllers\Admin\Configuracion\BarrioController;
use App\Http\Controllers\Admin\Configuracion\CalleController;
use App\Http\Controllers\Admin\Configuracion\SucursalController;
use App\Http\Controllers\Admin\Configuracion\DepositoController;
use App\Http\Controllers\Admin\Cliente\ClienteController;
use App\Http\Controllers\Admin\Compras\TipoIvaController;
use App\Http\Controllers\Admin\Compras\TipoComprobanteController;
use App\Http\Controllers\Admin\Configuracion\TimbradoController;
use App\Http\Controllers\Admin\Compras\TipoProveedorController;
use App\Http\Controllers\Admin\Compras\ProveedorController;
use App\Http\Controllers\Admin\Compras\ContactoProveedorController;
use App\Http\Controllers\Admin\product\marcaController;
use App\Http\Controllers\Admin\Compras\UnidadMedidaController;
use App\Http\Controllers\Admin\product\ProductoController;
use App\Http\Controllers\Admin\Compras\CompraController;
use App\Http\Controllers\Admin\Compras\AjusteInventarioController;
use App\Http\Controllers\Admin\Compras\MovimientoStockController;
use App\Http\Controllers\Admin\Compras\StockController;
use App\Http\Controllers\Admin\Auth\RolController;
use App\Http\Controllers\Admin\product\PrecioController;
use App\Http\Controllers\Admin\Compras\TipoAjusteController;
use App\Http\Controllers\Admin\Compras\ProductoEquivalenciaController;
use App\Http\Controllers\Admin\product\ConfiguracionPrecioController;
use App\Http\Controllers\Api\PerfilClienteController;
use App\Http\Controllers\Api\DireccionClienteController;
use App\Http\Controllers\Admin\Catalogo\CategoriaAtributoController;
use App\Http\Controllers\Admin\Catalogo\FichaTecnicaController;
use App\Http\Controllers\Admin\Configuracion\ConfiguracionTiendaController;
use App\Http\Controllers\Admin\Compras\NotaCreditoController;
use App\Http\Controllers\Admin\Compras\CuotaCompraController;
use App\Http\Controllers\Admin\Compras\CuentaPorPagarController;
use App\Http\Controllers\Admin\Compras\LibroCompraController;
use App\Http\Controllers\Admin\Compras\TimbradoProveedorController;
use App\Http\Controllers\Admin\Compras\PagoCompraController;
use App\Http\Controllers\Carrito\CarritoController;
use App\Http\Controllers\Admin\Cliente\TipoClienteController;
use App\Http\Controllers\Admin\Funcionario\CargoController;
use App\Http\Controllers\Admin\Funcionario\FuncionarioController;
use App\Http\Controllers\Admin\Seguridad\AuditoriaController;
use App\Http\Controllers\Admin\Configuracion\ConfiguracionCuotaController;
use App\Http\Controllers\Chat\ChatController;
use App\Http\Controllers\Admin\Chat\FaqTiendaController;
use App\Http\Controllers\Admin\Perfil\PerfilController as PerfilAdminController;
use App\Http\Controllers\Admin\Auth\PermisoController;
use App\Http\Controllers\Pedido\CheckoutController;

use App\Http\Controllers\Credito\SolicitudCreditoController;
use App\Http\Controllers\Api\FavoritoController;

use App\Http\Controllers\Admin\Configuracion\ConfiguracionEnvioController;
use App\Http\Controllers\Admin\Configuracion\TipoDocumentoController;
use App\Http\Controllers\Admin\Configuracion\TarifaEnvioController;

use App\Http\Controllers\Api\DatoFiscalClienteController;

use App\Http\Controllers\Admin\Pedido\PedidoController;

use App\Http\Controllers\Admin\Pedido\PedidoGestionController;

use App\Http\Controllers\Admin\Servicio\TipoDispositivoController;
use App\Http\Controllers\Admin\Servicio\FallaController;
use App\Http\Controllers\Admin\Servicio\TrabajoController;
use App\Http\Controllers\Servicio\ServicioClienteController;
use App\Http\Controllers\Admin\Servicio\SolicitudServicioController;
use App\Http\Controllers\Admin\Servicio\MostradorServicioController;
use App\Http\Controllers\Admin\Servicio\OrdenTecnicoController;
use App\Http\Controllers\Admin\Servicio\PresupuestoValidacionController;
use App\Http\Controllers\Admin\Servicio\PanelServicioController;
use App\Http\Controllers\Admin\Servicio\CobroServicioController;
use App\Http\Controllers\Servicio\PagoServicioController;
use App\Http\Controllers\Servicio\FacturaServicioClienteController;
use App\Http\Controllers\Admin\Servicio\FacturaServicioController;
use App\Http\Controllers\Admin\Reporte\ReporteConfigController;
use App\Http\Controllers\Admin\Reporte\DashboardController;
use App\Http\Controllers\Admin\Reporte\ReporteVentasController;
use App\Http\Controllers\Admin\Reporte\ReporteInventarioController;
use App\Http\Controllers\Admin\Reporte\ReporteExportacionController;
use App\Http\Controllers\Admin\Reporte\ReporteComprasController;
use App\Http\Controllers\Admin\Reporte\ReporteServicioController;
use App\Http\Controllers\Admin\Reporte\ReporteClientesController;
use App\Http\Controllers\Admin\Reporte\ReportePromocionesController;
use App\Http\Controllers\Admin\Reporte\ReporteChatbotController;
use App\Http\Controllers\Pedido\PagoPedidoController;
use App\Http\Controllers\Servicio\DiagnosticoPreliminarController;
use App\Http\Controllers\Pedido\PedidoClienteController;
use App\Http\Controllers\Admin\Reporte\ReporteComportamientoController;
use App\Http\Controllers\Api\ActividadController;
use App\Http\Controllers\Admin\Venta\VentaController;
use App\Http\Controllers\Admin\Servicio\ClasificacionSolicitudController;
use App\Http\Controllers\Admin\Inventario\InventarioInteligenteController;
use App\Http\Controllers\VinculacionPresencialController;
use App\Http\Controllers\Admin\Configuracion\PaginaInformativaController;
use App\Http\Controllers\Api\PaginaInformativaPublicaController;
use App\Http\Controllers\Api\FaqPublicoController;
use App\Http\Controllers\Api\ResenaPublicaController;
use App\Http\Controllers\Api\ResenaClienteController;
use App\Http\Controllers\Admin\Catalogo\ResenaController;
use App\Http\Controllers\Admin\Venta\NotaCreditoVentaController;
use App\Http\Controllers\Admin\Configuracion\PaginaNosotrosController;
use App\Http\Controllers\Admin\Configuracion\DatosContactoController;
use App\Http\Controllers\Api\PaginaInstitucionalController;
use App\Http\Controllers\Admin\Servicio\AnticipoDevolucionController;
use App\Http\Controllers\Api\RecomendacionController;

use App\Http\Controllers\Admin\Credito\SolicitudCreditoAdminController;
use App\Http\Controllers\Admin\Credito\CreditoServicioAdminController;
use App\Http\Controllers\Admin\Credito\PlanCuotaServicioController;

use App\Http\Controllers\Credito\CheckoutCreditoController;

use App\Http\Controllers\Admin\Venta\CajaController;
use App\Http\Controllers\Admin\Venta\CuentaPorCobrarController;

use App\Http\Controllers\Credito\MisCuotasController;



/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//     return $request->user();
// });
Route::group([
 
    //'middleware' => 'api',
    'prefix' => 'auth'
 
], function ($router) {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:registro')->name('register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
    Route::post('/login_ecommerce', [AuthController::class, 'login_ecommerce'])->middleware('throttle:login')->name('login_ecommerce');
    Route::post('/login_google', [AuthController::class, 'login_google'])->middleware('throttle:login')->name('login_google');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');
    Route::post('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/verified_auth', [AuthController::class, 'verified_auth'])->name('verified_auth');
    Route::post('/vincular_cuenta', [VinculacionPresencialController::class, 'vincular'])->middleware('throttle:6,1')->name('vincular_cuenta');

    Route::post('/verified_email', [AuthController::class, 'verified_email'])->middleware('throttle:recuperacion')->name('verified_email');
    Route::post('/verified_code', [AuthController::class, 'verified_code'])->middleware('throttle:recuperacion')->name('verified_code');
    Route::post('/new_password', [AuthController::class, 'new_password'])->middleware('throttle:recuperacion')->name('new_password');

});

// Mapa del sitio para buscadores (robots.txt de la tienda lo declara).
Route::get('sitemap.xml', \App\Http\Controllers\Api\SitemapController::class)->middleware('throttle:30,1');

// Catálogo público paginado — consumido por ProductoPublicoService (URL_SERVICIOS/productos, sin prefijo).
Route::get('productos', [VitrinaController::class, 'productos']);

// Rutas públicas del ecommerce (sin auth), consumidas por frontend-ecommerce.
Route::group([
    'prefix' => 'tienda',
], function ($router) {
    Route::get('home', [VitrinaController::class, 'home']);
    Route::get('sliders', [VitrinaController::class, 'sliders']);
    Route::get('producto/{slug}', [VitrinaController::class, 'detalle']);
    Route::get('producto/{slug}/stock-sucursales', [VitrinaController::class, 'stockSucursales']);   // <-- nueva
        // Reseñas visibles de un producto (público).
    Route::get('producto/{slug}/resenas', [ResenaPublicaController::class, 'index'])->middleware('throttle:60,1');
    // Testimonios del Home (reseñas reales destacadas).
    Route::get('resenas/destacadas', [ResenaPublicaController::class, 'destacadas'])->middleware('throttle:60,1');

    // Atención al Cliente y páginas institucionales (público)
    Route::get('paginas/{slug}', [PaginaInformativaPublicaController::class, 'show'])->middleware('throttle:60,1');
    Route::get('faq', [FaqPublicoController::class, 'index']);
    Route::get('nosotros', [PaginaInstitucionalController::class, 'nosotros'])->middleware('throttle:60,1');
    Route::get('contacto', [PaginaInstitucionalController::class, 'contacto'])->middleware('throttle:60,1');

    // NUEVO — filtro avanzado / catálogo con búsqueda:
    Route::get('productos/filtros', [VitrinaController::class, 'configFiltros']);
    Route::get('productos/buscar', [VitrinaController::class, 'buscar']);
    Route::get('categorias/menu', [VitrinaController::class, 'menuCategorias']);
	Route::get('productos/sugerencias', [VitrinaController::class, 'sugerencias'])->middleware('throttle:60,1');
	
	// Comparador de productos (hasta 4 slugs separados por coma).
    Route::get('productos/comparar', [VitrinaController::class, 'comparar'])->middleware('throttle:60,1');

    Route::get('productos/analizar-busqueda', [VitrinaController::class, 'analizarBusqueda'])->middleware('throttle:60,1');
    // Carrito de invitado: resuelve precios e imágenes sin persistir nada.
    Route::post('carrito/previsualizar', [CarritoController::class, 'previsualizar']);

    // Favoritos de invitado: resuelve productos desde ids guardados en el navegador.
    Route::post('favoritos/previsualizar', [FavoritoController::class, 'previsualizar'])->middleware('throttle:60,1');

    // MÓDULO 6 - ChatBot (público: invitado o cliente con JWT).
    Route::post('chat/mensajes', [ChatController::class, 'enviar'])->middleware('throttle:chat');
    Route::get('chat/{token}', [ChatController::class, 'historial'])->whereUuid('token')->middleware('throttle:60,1');

    // Análisis de comportamiento: vista de producto (invitado o cliente con JWT).
    Route::post('actividad/vista', [ActividadController::class, 'vista'])->middleware('throttle:60,1');

    // Sistema inteligente de recomendación (invitado o cliente con JWT).
    Route::get('recomendaciones/para-ti', [RecomendacionController::class, 'paraTi'])->middleware('throttle:60,1');
    Route::get('recomendaciones/producto/{slug}', [RecomendacionController::class, 'producto'])->middleware('throttle:60,1');
    Route::get('recomendaciones/tendencias', [RecomendacionController::class, 'tendencias'])->middleware('throttle:60,1');
    // Catálogo de estados de Solicitud de Crédito (público: se usa para
    // leyendas antes de loguear, ej. en "Mis Solicitudes").
    Route::get('credito/estados', [SolicitudCreditoController::class, 'estados']);

});

// Rutas privadas de tienda (requieren sesión de cliente autenticado).
Route::group([
    'middleware' => ['auth:api'],
    'prefix' => 'tienda',
], function ($router) {
    Route::post('carrito/sincronizar', [CarritoController::class, 'sincronizar']);
    Route::delete('carrito', [CarritoController::class, 'vaciar']);

    // --- Favoritos (wishlist) ---
    Route::get('favoritos/ids', [FavoritoController::class, 'ids']);
    Route::post('favoritos/sincronizar', [FavoritoController::class, 'sincronizar']);
    Route::get('favoritos', [FavoritoController::class, 'index']);
    Route::post('favoritos', [FavoritoController::class, 'store']);
    Route::delete('favoritos/{producto}', [FavoritoController::class, 'destroy'])->whereNumber('producto');
        // --- Reseñas de productos ---
    Route::get('producto/{slug}/resenas/mia', [ResenaClienteController::class, 'mia']);
    Route::post('producto/{slug}/resenas', [ResenaClienteController::class, 'store'])->middleware('throttle:10,1');
    Route::put('resenas/{id}', [ResenaClienteController::class, 'update'])->whereNumber('id')->middleware('throttle:10,1');
    Route::delete('resenas/{id}', [ResenaClienteController::class, 'destroy'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('pedidos/{numero}/resenas', [ResenaClienteController::class, 'porPedido']);
    
    // Debe ir ANTES del apiResource: si no, 'carrito/{carrito}' (destroy)
    // la intercepta y Laravel intenta castear "modalidad" como car_id.
    Route::delete('carrito/modalidad/{modalidad}', [CarritoController::class, 'vaciarModalidad']);

    Route::apiResource('carrito', CarritoController::class)
        ->only(['index', 'store', 'update', 'destroy']);

    // --- Checkout (módulo transaccional M3) ---
    // Paso 1: Entrega
    Route::get('checkout/entrega',  [CheckoutController::class, 'configEntrega']);
    Route::post('checkout/entrega', [CheckoutController::class, 'guardarEntrega']);

    
    // --- Paso 3: Confirmación ---
    Route::get('checkout/confirmacion', [CheckoutController::class, 'configConfirmacion']);   // <-- nuevo
    Route::post('checkout/confirmar',   [CheckoutController::class, 'confirmar']);            // <-- nuevo
   
	// --- Servicio técnico (M5) ---
    Route::get('servicios/config', [ServicioClienteController::class, 'config']);
    Route::get('servicios/costo-retiro/{dirId}', [ServicioClienteController::class, 'costoRetiro'])->whereNumber('dirId');
    Route::get('servicios', [ServicioClienteController::class, 'index']);
    Route::post('servicios', [ServicioClienteController::class, 'store'])->middleware('throttle:10,1');
	Route::get('servicios/{numero}/constancia/{tipo}', [ServicioClienteController::class, 'constancia'])
        ->where('numero', 'SS-[0-9]{4}-[0-9]+')->whereIn('tipo', ['recepcion', 'retiro']);
    Route::get('servicios/{numero}', [ServicioClienteController::class, 'show'])->where('numero', 'SS-[0-9]{4}-[0-9]+');
	Route::post('servicios/diagnostico-preliminar', [DiagnosticoPreliminarController::class, 'cliente'])->middleware('throttle:6,1');

	Route::post('servicios/{numero}/presupuesto/aprobar', [ServicioClienteController::class, 'aprobarPresupuesto'])
        ->where('numero', 'SS-[0-9]{4}-[0-9]+');
    Route::post('servicios/{numero}/presupuesto/rechazar', [ServicioClienteController::class, 'rechazarPresupuesto'])
        ->where('numero', 'SS-[0-9]{4}-[0-9]+');

    // --- Pago del servicio (C4). Espejo de tienda/pedidos/{numero}/pago ---
    Route::prefix('servicios/{numero}')->where(['numero' => 'SS-[0-9]{4}-[0-9]+'])->group(function () {
        Route::get('pago', [PagoServicioController::class, 'config']);
        Route::post('pago', [PagoServicioController::class, 'registrar'])->middleware('throttle:10,1');
        // GET descarga el comprobante, POST lo reemplaza (pago rechazado)
        Route::get('pagos/{pago}/comprobante', [PagoServicioController::class, 'comprobante'])->whereNumber('pago');
        Route::post('pagos/{pago}/comprobante', [PagoServicioController::class, 'reemplazarComprobante'])->whereNumber('pago');

        // Anticipo (seña) antes de LISTA: transferencia o billetera con comprobante
        Route::post('anticipo', [PagoServicioController::class, 'registrarAnticipo'])->middleware('throttle:10,1');
        Route::get('anticipo/kude', [FacturaServicioClienteController::class, 'kude'])->defaults('tipo', 'ANTICIPO');
        // Facturación del servicio: CI/RUC antes de pagar y descarga del KuDE
        Route::get('facturacion', [FacturaServicioClienteController::class, 'show']);
        Route::put('facturacion', [FacturaServicioClienteController::class, 'update'])->middleware('throttle:20,1');
        Route::get('factura/kude', [FacturaServicioClienteController::class, 'kude']);

        // Crédito del servicio (equipo LISTO): planes disponibles y solicitud en curso.
        // El wizard es el mismo del crédito de productos, con ?servicio=&cuotas=.
        Route::get('credito', [SolicitudCreditoController::class, 'servicio']);
    });

    // Paso 2: Facturación + Confirmar Pedido (crea el pedido y reserva stock)
    Route::get('checkout/facturacion',  [CheckoutController::class, 'configFacturacion']);
    Route::post('checkout/facturacion', [CheckoutController::class, 'guardarFacturacion']);
    Route::post('checkout/confirmar',   [CheckoutController::class, 'confirmar']);

    // línea 186
    // --- Mis Pedidos + Paso 3 (Pago de un pedido ya creado) ---
    Route::prefix('pedidos')->group(function () {          // 187
    Route::get('pendientes', [PedidoClienteController::class, 'pendientes']);
        Route::get('/', [PedidoClienteController::class, 'index']);
        Route::get('{numero}', [PedidoClienteController::class, 'show']);
        Route::get('{numero}/pagos/{pago}/comprobante', [PedidoClienteController::class, 'comprobante']);
        // KuDE (PDF) de la factura electrónica del pedido (CP-033a).
        Route::get('{numero}/factura/kude', [PedidoClienteController::class, 'kude']);

        Route::get('{numero}/pago', [PagoPedidoController::class, 'config']);       // 193
        Route::post('{numero}/pago', [PagoPedidoController::class, 'registrar']);    // 194
        Route::get('{numero}/resultado', [PagoPedidoController::class, 'resultado']); // 195

        // Reemplazo del comprobante de un pago rechazado. Misma URI que el
        // GET del comprobante, distinto verbo: el GET lo descarga, el POST
        // lo sustituye.
        Route::post('{numero}/pagos/{pago}/comprobante', [PagoPedidoController::class, 'reemplazarComprobante']); // 200
    });                                                       // 201

    Route::get('credito/disponibilidad', [SolicitudCreditoController::class, 'disponibilidad']);

    // --- Solicitud de Crédito (continúa el flujo del Carrito a Crédito) ---
    Route::get('credito/config', [SolicitudCreditoController::class, 'config']);

    Route::post('credito/personal',    [SolicitudCreditoController::class, 'guardarPersonal']);
    Route::post('credito/laboral',     [SolicitudCreditoController::class, 'guardarLaboral']);
    Route::post('credito/referencias', [SolicitudCreditoController::class, 'guardarReferencias']);

    Route::get('credito/confirmacion', [SolicitudCreditoController::class, 'configConfirmacion']);
    Route::post('credito/generar',     [SolicitudCreditoController::class, 'generar']);

    // --- "Mis solicitudes" y respuesta a la oferta aprobada (etapa D) ---
    // 'pendientes' va ANTES de '{id}': si no, Laravel intentaría tratar
    // "pendientes" como un scr_id. whereNumber() cierra el mismo hueco.
    Route::get('credito/solicitudes/pendientes', [SolicitudCreditoController::class, 'pendientes']);
    Route::get('credito/solicitudes',            [SolicitudCreditoController::class, 'index']);
    Route::get('credito/solicitudes/{id}',       [SolicitudCreditoController::class, 'show'])
        ->whereNumber('id');

    Route::post('credito/solicitudes/{id}/aceptar',  [SolicitudCreditoController::class, 'aceptar'])
        ->whereNumber('id')
        ->middleware('throttle:20,1');

    Route::post('credito/solicitudes/{id}/rechazar', [SolicitudCreditoController::class, 'rechazar'])
        ->whereNumber('id')
        ->middleware('throttle:20,1');

    // --- Checkout de la solicitud aceptada (etapa D) ---
    Route::get('credito/solicitudes/{id}/checkout', [CheckoutCreditoController::class, 'contexto'])
        ->whereNumber('id');

    Route::post('credito/solicitudes/{id}/checkout/confirmar', [CheckoutCreditoController::class, 'confirmar'])
        ->whereNumber('id')
        ->middleware('throttle:10,1');

        // --- Mis Cuotas: sección propia del cliente ---
    Route::get('cuotas', [MisCuotasController::class, 'listar']);

    Route::get('cuotas/pedido/{numero}', [MisCuotasController::class, 'index']);
    Route::get('cuotas/pedido/{numero}/factura', [MisCuotasController::class, 'factura']);

    // Pantalla de pago: las cuotas elegidas viajan en la query, así el
    // link es reanudable (el cliente puede recargar sin perder nada).
    Route::get('cuotas/pedido/{numero}/pago', [MisCuotasController::class, 'configPago']);

    // Servicio técnico financiado: mismas pantallas, por número de servicio.
    Route::prefix('cuotas/servicio/{numero}')->where(['numero' => 'SS-[0-9]{4}-[0-9]+'])->group(function () {
        Route::get('/', [MisCuotasController::class, 'index'])->defaults('tipo', MisCuotasController::SERVICIO);
        Route::get('/factura', [MisCuotasController::class, 'factura'])->defaults('tipo', MisCuotasController::SERVICIO);
        Route::get('/pago', [MisCuotasController::class, 'configPago'])->defaults('tipo', MisCuotasController::SERVICIO);
    });

    // Las cuotas viajan en el cuerpo: un cobro puede cubrir varias.
    Route::post('cuotas/pagar', [MisCuotasController::class, 'pagar'])
        ->middleware('throttle:20,1');

    Route::get('cuotas/pagos/{pago}/resultado', [MisCuotasController::class, 'resultadoPago'])
        ->whereNumber('pago');

    // El comprobante cuelga del MEDIO, no de la declaración: un cobro
    // dividido en dos transferencias lleva dos archivos distintos.
    Route::get('cuotas/medios/{medio}/comprobante', [MisCuotasController::class, 'verComprobante'])
        ->whereNumber('medio');

    Route::post('cuotas/medios/{medio}/comprobante', [MisCuotasController::class, 'reemplazarComprobante'])
        ->whereNumber('medio')
        ->middleware('throttle:20,1');
 });


 
 // Servicio técnico - Bandeja de solicitudes (A1) y recepción (A2)
Route::prefix('admin/servicios/solicitudes')->middleware('auth:api')->group(function () {
    // Detalle: lo pueden ver la bandeja (solicitudes.ver) y el panel general (panel.ver).
    // Va fuera del grupo con 'permiso:servicios.solicitudes.ver' porque los middleware
    // de un grupo se acumulan (AND) y bloquearían a quien solo tiene panel.ver.
    Route::get('/{id}', [SolicitudServicioController::class, 'show'])
        ->whereNumber('id')
        ->middleware('permiso:servicios.solicitudes.ver,servicios.panel.ver');

    Route::middleware('permiso:servicios.solicitudes.ver')->group(function () {
        Route::get('/config', [SolicitudServicioController::class, 'config']);
        Route::get('/', [SolicitudServicioController::class, 'index']);
        Route::post('/{id}/agendar-retiro', [SolicitudServicioController::class, 'agendarRetiro'])->whereNumber('id');
        Route::post('/{id}/en-transito', [SolicitudServicioController::class, 'enTransito'])->whereNumber('id');
        Route::post('/{id}/rechazar', [SolicitudServicioController::class, 'rechazar'])->whereNumber('id');
        Route::post('/{id}/recepcion', [SolicitudServicioController::class, 'confirmarRecepcion'])->whereNumber('id');

        // Ingreso presencial (mostrador): alta rápida de cliente + solicitud recibida en una transacción
        Route::prefix('mostrador')->group(function () {
            Route::get('/config', [MostradorServicioController::class, 'config']);
            Route::get('/clientes', [MostradorServicioController::class, 'buscarClientes']);
            Route::post('/diagnostico-preliminar', [DiagnosticoPreliminarController::class, 'mostrador'])->middleware('throttle:20,1');
            Route::post('/clientes', [MostradorServicioController::class, 'crearCliente']);
            Route::put('/clientes/{cliId}/documento', [MostradorServicioController::class, 'completarDocumento'])->whereNumber('cliId');
            Route::post('/clientes/{cliId}/codigo-vinculacion', [MostradorServicioController::class, 'reemitirCodigo'])->whereNumber('cliId')->middleware('throttle:10,1');
            Route::get('/clientes/{cliId}/garantias', [MostradorServicioController::class, 'garantias'])->whereNumber('cliId');
            Route::get('/clientes/{cliId}/reclamables', [MostradorServicioController::class, 'reclamables'])->whereNumber('cliId');
            Route::get('/reclamo/{numero}', [MostradorServicioController::class, 'reclamo'])->where('numero', 'SS-[0-9]{4}-[0-9]+');
            Route::post('/', [MostradorServicioController::class, 'store']);
        });
    });
});

// Punto 7 - Clasificación automática de solicitudes (IA): consulta, corrección y reclasificación.
// La usan la bandeja (solicitudes.ver) y el técnico (tecnico.ver).
Route::prefix('admin/servicios/clasificacion')
    ->middleware(['auth:api', 'permiso:servicios.solicitudes.ver,servicios.tecnico.ver'])
    ->group(function () {
        Route::get('/config', [ClasificacionSolicitudController::class, 'config']);
        Route::get('/{sseId}', [ClasificacionSolicitudController::class, 'show'])->whereNumber('sseId');
        Route::put('/{sseId}', [ClasificacionSolicitudController::class, 'update'])->whereNumber('sseId');
        Route::post('/{sseId}/confirmar', [ClasificacionSolicitudController::class, 'confirmar'])->whereNumber('sseId');
        Route::post('/{sseId}/reclasificar', [ClasificacionSolicitudController::class, 'reclasificar'])
            ->whereNumber('sseId')->middleware('throttle:10,1');
    });

Route::group([
    'middleware'=> ['auth:api', 'permiso:dashboard.ver'],   // <- solo agregar esta línea
    'prefix'=> 'admin'
], function ($router) {
    /*
    | Este grupo exige solo 'dashboard.ver', que tienen TODOS los roles del
    | panel. Por eso cada módulo declara además su propio permiso: el de la
    | pantalla que lo administra (el mismo código que usa el menú, ver
    | App\Support\OpcionesAdmin). Quedan solo con 'dashboard.ver' los
    | "select" y "config" de catálogos que otros formularios cargan como
    | listas desplegables (ciudades, sucursales, tipos de documento...).
    | Si una pantalla nueva necesita datos de otro módulo, agregá su permiso
    | a la lista del grupo de LECTURA de ese módulo, nunca a la de escritura.
    */

    // --- Publicación web: sliders ---
    Route::middleware('permiso:sliders.ver,sliders.gestionar')->group(function () {
        Route::get('sliders-destinos', [SliderController::class, 'destinos']);
        Route::resource('sliders', SliderController::class);
        Route::post('sliders/{id}', [SliderController::class, 'update']);
    });

    // --- Atributos y propiedades ---
    Route::middleware('permiso:atributos.ver,atributos.gestionar')->group(function () {
        Route::get('atributos', [AtributoController::class, 'index']);
        Route::post('atributos', [AtributoController::class, 'store']);
        Route::put('atributos/{id}', [AtributoController::class, 'update']);
        Route::delete('atributos/{id}', [AtributoController::class, 'destroy']);

        Route::post('propiedades', [AtributoController::class, 'storePropiedad']);
        Route::delete('propiedades/{id}', [AtributoController::class, 'destroyPropiedad']);
    });

    // --- Especificaciones de producto (ficha) ---
    Route::middleware('permiso:atributos.ver,productos.ver,publicaciones.ver,plantillas-ficha.ver')->group(function () {
        Route::get('especificaciones', [EspecificacionProductoController::class, 'index']);
        Route::post('especificaciones', [EspecificacionProductoController::class, 'store']);
        Route::put('especificaciones/{id}', [EspecificacionProductoController::class, 'update']);
        Route::delete('especificaciones/{id}', [EspecificacionProductoController::class, 'destroy']);
        Route::post('especificaciones/duplicar', [EspecificacionProductoController::class, 'duplicar']);
    });

    // --- Cupones y campañas de descuento ---
    // La configuración de cupones también la carga el formulario de campañas.
    Route::get("cupones/config", [CuponeController::class, "config"])
        ->middleware('permiso:cupones.ver,descuentos.ver');
    Route::resource("cupones", CuponeController::class)->middleware('permiso:cupones.ver');

    Route::middleware('permiso:descuentos.ver')->group(function () {
        Route::resource("discounts", DiscountController::class);
    });
    Route::get('discounts/producto/{id}/vigentes', [DiscountController::class, 'vigentesPorProducto'])
        ->middleware('permiso:descuentos.ver,productos.ver,publicaciones.ver');

    // Módulo Configuracion: Fase 1 ---
    Route::middleware('permiso:empresas.ver')->group(function () {
        Route::patch('empresas/{id}/estado', [EmpresaController::class, 'toggleEstado']);
        Route::apiResource('empresas', EmpresaController::class);
    });

    // Contenido del sitio web: Atención al Cliente, Sobre nosotros y Contacto.
    // Antes solo exigía 'dashboard.ver' (cualquier usuario del panel podía editar Términos).
    Route::middleware('permiso:contenido-web.gestionar')->group(function () {
        Route::get('paginas-informativas', [PaginaInformativaController::class, 'index']);
        Route::get('paginas-informativas/{id}', [PaginaInformativaController::class, 'show']);
        Route::patch('paginas-informativas/{id}', [PaginaInformativaController::class, 'update']);

        Route::get('pagina-nosotros', [PaginaNosotrosController::class, 'show']);
        Route::put('pagina-nosotros', [PaginaNosotrosController::class, 'update']);
        Route::post('pagina-nosotros/imagen', [PaginaNosotrosController::class, 'subirImagen'])->middleware('throttle:10,1');
        Route::delete('pagina-nosotros/imagen', [PaginaNosotrosController::class, 'eliminarImagen']);

        Route::get('datos-contacto', [DatosContactoController::class, 'show']);
        Route::put('datos-contacto', [DatosContactoController::class, 'update']);
    });

    // ---- Catálogos: select/config libres para el panel, ABM con permiso ----

    //Sucursales
    Route::get('sucursales/config', [SucursalController::class, 'config']);
    Route::get('sucursales/select', [SucursalController::class, 'select']);
    Route::middleware('permiso:sucursales.ver')->group(function () {
        Route::patch('sucursales/{id}/estado', [SucursalController::class, 'toggleEstado']);
        Route::apiResource('sucursales', SucursalController::class)
            ->parameters(['sucursales' => 'sucursal']); // fuerza el nombre del parámetro a 'sucursal' Para Ciudad
    });

    //Departamentos
    Route::get('departamentos/select', [DepartamentoController::class, 'select']);
    Route::middleware('permiso:departamentos.ver')->group(function () {
        Route::patch('departamentos/{id}/estado', [DepartamentoController::class, 'toggleEstado']);
        Route::apiResource('departamentos', DepartamentoController::class);
    });

    //Ciudades
    Route::get('ciudades/config', [CiudadController::class, 'config']);
    Route::get('ciudades/select', [CiudadController::class, 'select']);
    Route::middleware('permiso:ciudades.ver')->group(function () {
        Route::patch('ciudades/{id}/estado', [CiudadController::class, 'toggleEstado']);
        Route::apiResource('ciudades', CiudadController::class);
    });

    //Barrios y calles (sin opción propia en el menú: van con Ciudades)
    Route::get('barrios/config', [BarrioController::class, 'config']);
    Route::get('barrios/select', [BarrioController::class, 'select']);
    Route::get('calles/config', [CalleController::class, 'config']);
    Route::get('calles/select', [CalleController::class, 'select']);
    Route::middleware('permiso:ciudades.ver,departamentos.ver')->group(function () {
        Route::patch('barrios/{id}/estado', [BarrioController::class, 'toggleEstado']);
        Route::apiResource('barrios', BarrioController::class);

        Route::patch('calles/{id}/estado', [CalleController::class, 'toggleEstado']);
        Route::apiResource('calles', CalleController::class);
    });

    // --- Tipos de documento ---
    Route::get('tipos-documento/select', [TipoDocumentoController::class, 'select']);
    Route::middleware('permiso:tipos-documento.ver')->group(function () {
        Route::patch('tipos-documento/{id}/estado', [TipoDocumentoController::class, 'toggleEstado']);
        Route::apiResource('tipos-documento', TipoDocumentoController::class)->parameters(['tipos-documento' => 'id']);
    });

    Route::get('depositos/config', [DepositoController::class, 'config']);
    Route::get('depositos/select', [DepositoController::class, 'select']);
    Route::middleware('permiso:depositos.ver')->group(function () {
        Route::patch('depositos/{id}/estado', [DepositoController::class, 'toggleEstado']);
        Route::patch('depositos/{id}/principal', [DepositoController::class, 'marcarPrincipal']);
        Route::apiResource('depositos', DepositoController::class);
    });

    // --- Clientes (datos personales: todo con permiso) ---
    Route::middleware('permiso:clientes.ver')->group(function () {
        Route::get("clientes/config", [ClienteController::class, "config"]);
        Route::get("clientes/buscar-persona", [ClienteController::class, "buscarPersona"]);
        Route::patch("clientes/{cliente}/estado", [ClienteController::class, "cambiarEstado"]);
        Route::resource("clientes", ClienteController::class)
        ->only(['index','store','update','destroy']);
        Route::post("clientes/{cliente}/codigo-vinculacion", [ClienteController::class, "codigoVinculacion"])
            ->whereNumber('cliente')->middleware('throttle:20,1');
    });

    // --- Tipos de cliente ---
    Route::get('tipos-cliente/select', [TipoClienteController::class, 'select']);
    Route::middleware('permiso:tipos-cliente.ver')->group(function () {
        Route::patch('tipos-cliente/{id}/estado', [TipoClienteController::class, 'toggleEstado']);
        Route::apiResource('tipos-cliente', TipoClienteController::class)->parameters(['tipos-cliente' => 'id']);
    });

    Route::get('cargos/select', [CargoController::class, 'select']);
    Route::middleware('permiso:cargos.ver')->group(function () {
        Route::patch('cargos/{id}/estado', [CargoController::class, 'toggleEstado']);
        Route::apiResource('cargos', CargoController::class)->parameters(['cargos' => 'id']);
    });

    // --- Funcionarios (datos personales: todo con permiso) ---
    Route::middleware('permiso:funcionarios.ver')->group(function () {
        Route::get('funcionarios/config', [FuncionarioController::class, 'config']);
        Route::get('funcionarios/buscar-persona', [FuncionarioController::class, 'buscarPersona']);
        Route::patch('funcionarios/{id}/estado', [FuncionarioController::class, 'cambiarEstado']);
        Route::apiResource('funcionarios', FuncionarioController::class)->only(['index', 'store', 'update', 'destroy']) ->parameters(['funcionarios' => 'id']);
    });

    //Para Tipo_iva, Tipo_Comprobante, Timbrado
    Route::get('tipos-iva/select', [TipoIvaController::class, 'select']);
    Route::middleware('permiso:tipos-iva.ver')->group(function () {
        Route::patch('tipos-iva/{id}/estado', [TipoIvaController::class, 'toggleEstado']);
        Route::apiResource('tipos-iva', TipoIvaController::class);
    });

    Route::get('tipos-comprobante/select', [TipoComprobanteController::class, 'select']);
    Route::middleware('permiso:tipos-comprobante.ver')->group(function () {
        Route::patch('tipos-comprobante/{id}/estado', [TipoComprobanteController::class, 'toggleEstado']);
        Route::apiResource('tipos-comprobante', TipoComprobanteController::class);
    });

    // --- Timbrados ---
    Route::get('timbrados/config', [TimbradoController::class, 'config']);
    Route::get('timbrados/select', [TimbradoController::class, 'select']);
    Route::middleware('permiso:timbrados.ver')->group(function () {
        Route::patch('timbrados/{id}/estado', [TimbradoController::class, 'toggleEstado']);
        Route::apiResource('timbrados', TimbradoController::class);
    });

    // --- Modulo Compras: Fase 3 (proveedores) ---
    //--Tipo_Proveedores
    Route::get('tipos-proveedor/select', [TipoProveedorController::class, 'select']);
    Route::middleware('permiso:tipos-proveedor.ver')->group(function () {
        Route::patch('tipos-proveedor/{id}/estado', [TipoProveedorController::class, 'toggleEstado']);
        Route::apiResource('tipos-proveedor', TipoProveedorController::class);
    });

    //--Proveedores y Contactos
    Route::get('proveedores/config', [ProveedorController::class, 'config']);
    Route::get('proveedores/select', [ProveedorController::class, 'select']);
    Route::middleware('permiso:proveedores.ver')->group(function () {
        Route::patch('proveedores/{id}/estado', [ProveedorController::class, 'toggleEstado']);
        Route::apiResource('proveedores', ProveedorController::class);

        // --- Contactos de proveedor (sin config/select: se usan solo desde
        //     dentro del formulario de un proveedor puntual) ---
        Route::patch('contactos-proveedor/{id}/estado', [ContactoProveedorController::class, 'toggleEstado']);
        Route::apiResource('contactos-proveedor', ContactoProveedorController::class);
    });

    // --- Timbrados de proveedor (sub-recurso de Proveedor; también se cargan
    //     desde la factura de compra) ---
    Route::middleware('permiso:proveedores.ver,facturas-compra.ver')->group(function () {
        Route::get('timbrados-proveedor/config', [TimbradoProveedorController::class, 'config']);
        Route::patch('timbrados-proveedor/{id}/estado', [TimbradoProveedorController::class, 'toggleEstado']);
        Route::apiResource('timbrados-proveedor', TimbradoProveedorController::class)->except('show');
    });

    // --- Unidades de medida ---
    Route::get('unidades-medida/select', [UnidadMedidaController::class, 'select']);
    Route::middleware('permiso:unidades-medida.ver')->group(function () {
        Route::patch('unidades-medida/{id}/estado', [UnidadMedidaController::class, 'toggleEstado']);
        Route::apiResource('unidades-medida', UnidadMedidaController::class);
    });

    // --- Productos ---
    // LECTURA: además de Productos, la usan ajustes, facturas de compra,
    // publicación web, plantillas, inventario inteligente, cuotas, precios y stock.
    Route::get('ecommerce/menus', [VitrinaController::class, 'menus']);
    Route::middleware('permiso:productos.ver,ajustes-inventario.ver,facturas-compra.ver,publicaciones.ver,'
        . 'plantillas-ficha.ver,inventario-inteligente.ver,cuotas.ver,precios.ver,stock.ver,kardex.ver')
        ->group(function () {
            Route::get('productos/config', [ProductoController::class, 'config']);
            Route::get('productos/select', [ProductoController::class, 'select']);
            Route::apiResource('productos', ProductoController::class)->only(['index', 'show']);
            Route::apiResource('producto-equivalencias', ProductoEquivalenciaController::class)->only(['index']);
        });
    // ESCRITURA: solo la pantalla Productos.
    Route::middleware('permiso:productos.ver')->group(function () {
        Route::patch('productos/{id}/estado', [ProductoController::class, 'toggleEstado']);
        Route::apiResource('productos', ProductoController::class)->except(['index', 'show']);

        // --- Equivalencias de unidad por producto (sin config/select: se usan
        //solo desde dentro del formulario de un producto puntual) ---
        Route::patch('producto-equivalencias/{id}/estado', [ProductoEquivalenciaController::class, 'toggleEstado']);
        Route::apiResource('producto-equivalencias', ProductoEquivalenciaController::class)->except(['index', 'show']);
    });

    // --- Configuración de Cuotas por producto (Gestión de Cuotas) ---
    Route::middleware('permiso:cuotas.ver')->group(function () {
        Route::get('configuraciones-cuota/productos', [ConfiguracionCuotaController::class, 'productos']);
        Route::patch('configuraciones-cuota/{id}/estado', [ConfiguracionCuotaController::class, 'toggleEstado']);
        Route::apiResource('configuraciones-cuota', ConfiguracionCuotaController::class)->except(['show']);
    });

    // --- Publicación Web (ficha pública de un producto) ---
    Route::middleware('permiso:publicaciones.ver,productos.ver')->group(function () {
        Route::get('productos/{producto}/publicacion', [PublicacionWebController::class, 'show']);
        Route::post('productos/{producto}/publicacion', [PublicacionWebController::class, 'guardar']);
        Route::delete('productos/{producto}/publicacion/imagenes/{imagen}', [PublicacionWebController::class, 'eliminarImagen']);
    });
    Route::get('productos/{producto}/ficha-tecnica', [FichaTecnicaController::class, 'show'])
        ->middleware('permiso:publicaciones.ver,productos.ver,plantillas-ficha.ver');


    // --- Compras (modulo transaccional: sin apiResource, sin toggleEstado) ---
    // LECTURA: facturas de compra, cuentas por pagar y libro de compras.
    Route::middleware('permiso:facturas-compra.ver,cuentas-por-pagar.ver,libro-compra.ver')->group(function () {
        Route::get('compras/config', [CompraController::class, 'config']);
        Route::get('compras', [CompraController::class, 'index']);
        Route::get('compras/{id}', [CompraController::class, 'show']);
        Route::get('compras/{id}/notas-credito/config', [NotaCreditoController::class, 'config']);
        Route::get('compras/{id}/notas-credito', [NotaCreditoController::class, 'index']);
        // --- Cuotas de credito de Compras ---
        Route::get('compras/{id}/cuotas', [CuotaCompraController::class, 'index']);
    });
    // ESCRITURA: solo Facturas de compra.
    Route::middleware('permiso:facturas-compra.ver')->group(function () {
        Route::post('compras', [CompraController::class, 'store']);
        Route::patch('compras/{id}/anular', [CompraController::class, 'anular']);
        Route::post('compras/{id}/notas-credito', [NotaCreditoController::class, 'store']);
    });

    //--Ajuste Inventario
    Route::middleware('permiso:ajustes-inventario.ver')->group(function () {
        Route::get('ajustes-inventario/config', [AjusteInventarioController::class, 'config']);
        Route::get('ajustes-inventario', [AjusteInventarioController::class, 'index']);
        Route::get('ajustes-inventario/{id}', [AjusteInventarioController::class, 'show']);
        Route::post('ajustes-inventario', [AjusteInventarioController::class, 'store']);
        Route::patch('ajustes-inventario/{id}/confirmar', [AjusteInventarioController::class, 'confirmar']);
        Route::patch('ajustes-inventario/{id}/anular', [AjusteInventarioController::class, 'anular']);
        Route::delete('ajustes-inventario/{id}', [AjusteInventarioController::class, 'destroy']);
    });

    // --- Movimiento_Stock (solo lectura)
    Route::middleware('permiso:kardex.ver')->group(function () {
        Route::get('movimientos-stock/config', [MovimientoStockController::class, 'config']);
        Route::get('movimientos-stock', [MovimientoStockController::class, 'index']);
    });

    // --- Stock_actual (solo lectura)
    Route::middleware('permiso:stock.ver')->group(function () {
        Route::get('stock/config', [StockController::class, 'config']);
        Route::get('stock', [StockController::class, 'index']);
    });

    // --- Roles: antes bastaba 'dashboard.ver' (cualquier usuario del panel podía crearlos o borrarlos) ---
    Route::middleware('permiso:roles.gestionar')->group(function () {
        Route::get('roles/config', [RolController::class, 'config']);
        Route::patch('roles/{id}/estado', [RolController::class, 'toggleEstado']);
        Route::apiResource('roles', RolController::class);
    });

	// --- Permisos por rol (matriz de acceso a las opciones del panel) ---
    Route::middleware('permiso:permisos.gestionar')->group(function () {
        Route::get('permisos/matriz', [PermisoController::class, 'matriz']);
        Route::put('permisos/matriz', [PermisoController::class, 'guardar']);
    });


    //Precios
    Route::middleware('permiso:precios.ver')->group(function () {
        Route::get('precios', [PrecioController::class, 'index']);
        Route::get('precios/{id}', [PrecioController::class, 'show']);
        Route::patch('precios/{id}', [PrecioController::class, 'update']);
    });

    Route::get('tipos-ajuste/select', [TipoAjusteController::class, 'select']);
    Route::middleware('permiso:tipos-ajuste.ver')->group(function () {
        Route::patch('tipos-ajuste/{id}/estado', [TipoAjusteController::class, 'toggleEstado']);
        Route::apiResource('tipos-ajuste', TipoAjusteController::class);
    });

    // Configuración general de precios (singleton: solo show/update)
    Route::middleware('permiso:configuracion-margen.ver')->group(function () {
        Route::get('configuracion-precio', [ConfiguracionPrecioController::class, 'show']);
        Route::patch('configuracion-precio', [ConfiguracionPrecioController::class, 'update']);
    });

    // Configuración general de la tienda (singleton: avisos de stock).
    // La edita Alertas de stock y también la pantalla Métodos de pago.
    Route::middleware('permiso:alertas-stock.ver,metodos-pago.ver')->group(function () {
        Route::get('configuracion-tienda', [ConfiguracionTiendaController::class, 'show']);
        Route::patch('configuracion-tienda', [ConfiguracionTiendaController::class, 'update']);
    });

    // Configuración de envío (singleton: gratis / fijo / sucursal)
    Route::middleware('permiso:configuracion-envio.ver')->group(function () {
        Route::get('configuracion-envio', [ConfiguracionEnvioController::class, 'show']);
        Route::patch('configuracion-envio', [ConfiguracionEnvioController::class, 'update']);
    });

    // Tarifas por sucursal + ciudad (solo relevante cuando el modo es "sucursal")
    Route::apiResource('tarifas-envio', TarifaEnvioController::class)->except(['show'])
        ->middleware('permiso:tarifas-envio.ver');

    // --- Auditoría (solo lectura). Reservada a quien tenga 'usuarios.ver' (el Vendedor no lo tiene) ---
    Route::middleware('permiso:auditoria.ver')->prefix('seguridad')->group(function () { 
        Route::get('historial-password', [AuditoriaController::class, 'historialPassword']);
        Route::get('sesiones',           [AuditoriaController::class, 'sesiones']);
        Route::get('intentos-sesion',    [AuditoriaController::class, 'intentosSesion']);
        Route::get('tokens',             [AuditoriaController::class, 'tokens']);
    });

    // --- Cuentas por Pagar (reporte transversal sobre cuota_compra) ---
    // --- Pagos de compra (1 pago = 1 cuota) ---
    Route::middleware('permiso:cuentas-por-pagar.ver')->group(function () {
        Route::get('cuentas-por-pagar/config', [CuentaPorPagarController::class, 'config']);
        Route::get('cuentas-por-pagar', [CuentaPorPagarController::class, 'index']);
        Route::post('pagos-compra', [PagoCompraController::class, 'store']);
        Route::patch('pagos-compra/{id}/anular', [PagoCompraController::class, 'anular']);
    });

    // --- Libro de Compras (reporte transversal: FC + NC) ---
    Route::middleware('permiso:libro-compra.ver')->group(function () {
        Route::get('libro-compra/config', [LibroCompraController::class, 'config']);
        Route::get('libro-compra', [LibroCompraController::class, 'index']);
    });

    // --- Plantillas de Ficha Técnica ---
    Route::middleware('permiso:plantillas-ficha.ver,publicaciones.ver,productos.ver')->group(function () {
        Route::get('categoria-atributos/categorias', [CategoriaAtributoController::class, 'categorias']);
        Route::get('categoria-atributos/config', [CategoriaAtributoController::class, 'config']);
        Route::get('categoria-atributos', [CategoriaAtributoController::class, 'index'])->name('categoria-atributos.index');
    });
    Route::apiResource('categoria-atributos', CategoriaAtributoController::class)->except(['index', 'show'])
        ->middleware('permiso:plantillas-ficha.ver');

    // --- Reseñas de productos (moderación) ---
    // Antes estaba anidado dentro del grupo del chatbot y exigía los DOS permisos.
    Route::middleware('permiso:resenas.gestionar')->group(function () {
        Route::get('resenas', [ResenaController::class, 'index']);
        Route::patch('resenas/{id}/estado', [ResenaController::class, 'cambiarEstado'])->whereNumber('id');
        Route::put('resenas/{id}/respuesta', [ResenaController::class, 'responder'])->whereNumber('id');
        Route::delete('resenas/{id}', [ResenaController::class, 'destroy'])->whereNumber('id');
    });

	 // --- MÓDULO 6 - ChatBot: información de la tienda ---
    Route::middleware('permiso:chatbot.gestionar')->group(function () {
        Route::get('faq-tienda/config', [FaqTiendaController::class, 'config']);
        Route::patch('faq-tienda/{id}/estado', [FaqTiendaController::class, 'toggleEstado']);
        Route::apiResource('faq-tienda', FaqTiendaController::class)->except(['show'])->parameters(['faq-tienda' => 'id']);
    });


	// ===== Servicio Técnico - Catálogos =====
    Route::middleware('permiso:tipos-dispositivo.ver')->group(function () {
        Route::get('tipos-dispositivo/select', [TipoDispositivoController::class, 'select']);
        Route::patch('tipos-dispositivo/{id}/estado', [TipoDispositivoController::class, 'toggleEstado']);
        Route::apiResource('tipos-dispositivo', TipoDispositivoController::class)->parameters(['tipos-dispositivo' => 'id']);
    });

    // select también lo usa el técnico en el diagnóstico (T2)
    Route::get('fallas/select', [FallaController::class, 'select'])
        ->middleware('permiso:fallas.ver,servicios.tecnico.ver');
    Route::middleware('permiso:fallas.ver')->group(function () {
        Route::get('fallas/config', [FallaController::class, 'config']);
        Route::patch('fallas/{id}/estado', [FallaController::class, 'toggleEstado']);
        Route::apiResource('fallas', FallaController::class)->parameters(['fallas' => 'id']);
    });

    // select también lo usa el técnico en el presupuesto (T3)
    Route::get('trabajos/select', [TrabajoController::class, 'select'])
        ->middleware('permiso:trabajos.ver,servicios.tecnico.ver');
    Route::middleware('permiso:trabajos.ver')->group(function () {
        Route::get('trabajos/config', [TrabajoController::class, 'config']);
        Route::patch('trabajos/{id}/estado', [TrabajoController::class, 'toggleEstado']);
        Route::apiResource('trabajos', TrabajoController::class)->parameters(['trabajos' => 'id']);
    });
});

// Servicio técnico - Ruta exclusiva del técnico (T1, T2)
Route::prefix('admin/servicios/tecnico/ordenes')
    ->middleware(['auth:api', 'permiso:servicios.tecnico.ver'])
    ->group(function () {
        Route::get('/', [OrdenTecnicoController::class, 'index']);
        Route::get('/{sseId}', [OrdenTecnicoController::class, 'show'])->whereNumber('sseId');
        Route::get('/{sseId}/config', [OrdenTecnicoController::class, 'config'])->whereNumber('sseId');
        Route::get('/{sseId}/clave', [OrdenTecnicoController::class, 'clave'])->whereNumber('sseId');
        Route::post('/{sseId}/iniciar', [OrdenTecnicoController::class, 'iniciar'])->whereNumber('sseId');
        Route::post('/{sseId}/diagnostico', [OrdenTecnicoController::class, 'diagnostico'])->whereNumber('sseId');
        Route::post('/{sseId}/no-reparable', [OrdenTecnicoController::class, 'noReparable'])->whereNumber('sseId');

        // Garantía de compra: el taller gestiona el reclamo con la empresa responsable
        Route::post('/{sseId}/garantia/iniciar', [OrdenTecnicoController::class, 'iniciarGarantia'])->whereNumber('sseId');
        Route::put('/{sseId}/garantia', [OrdenTecnicoController::class, 'guardarGarantia'])->whereNumber('sseId');
        Route::post('/{sseId}/garantia/enviar', [OrdenTecnicoController::class, 'enviarGarantia'])->whereNumber('sseId');
        Route::post('/{sseId}/garantia/resolver', [OrdenTecnicoController::class, 'resolverGarantia'])->whereNumber('sseId');
		
		Route::get('/{sseId}/productos', [OrdenTecnicoController::class, 'productos'])->whereNumber('sseId');
        Route::put('/{sseId}/presupuesto', [OrdenTecnicoController::class, 'guardarPresupuesto'])->whereNumber('sseId');
        Route::post('/{sseId}/presupuesto/enviar', [OrdenTecnicoController::class, 'enviarPresupuesto'])->whereNumber('sseId');
		
		Route::post('/{sseId}/reparacion/iniciar', [OrdenTecnicoController::class, 'iniciarReparacion'])->whereNumber('sseId');
        Route::put('/{sseId}/repuestos', [OrdenTecnicoController::class, 'guardarRepuestos'])->whereNumber('sseId');
        Route::post('/{sseId}/finalizar', [OrdenTecnicoController::class, 'finalizar'])->whereNumber('sseId');
        Route::post('/{sseId}/presupuesto/complementario', [OrdenTecnicoController::class, 'abrirComplementario'])->whereNumber('sseId');
        Route::delete('/{sseId}/presupuesto/complementario', [OrdenTecnicoController::class, 'descartarComplementario'])->whereNumber('sseId');
    
        Route::get('/{sseId}/diagnostico-preliminar', [DiagnosticoPreliminarController::class, 'tecnico'])->whereNumber('sseId');
    });

// Servicio técnico - Validación de presupuestos (control de precios)
Route::prefix('admin/servicios/presupuestos')
    ->middleware(['auth:api', 'permiso:servicios.presupuestos.ver'])
    ->group(function () {
        Route::get('/', [PresupuestoValidacionController::class, 'index']);
        Route::get('/{id}', [PresupuestoValidacionController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/validar', [PresupuestoValidacionController::class, 'validar'])->whereNumber('id');
        Route::post('/{id}/devolver', [PresupuestoValidacionController::class, 'devolver'])->whereNumber('id');
    });
	
	// Servicio técnico - Panel general (A3), entrega (A5) y constancias
Route::prefix('admin/servicios/panel')->middleware('auth:api')->group(function () {
    Route::get('/{id}/constancia/{tipo}', [PanelServicioController::class, 'constancia'])
        ->whereNumber('id')->whereIn('tipo', ['recepcion', 'retiro'])
        ->middleware('permiso:servicios.solicitudes.ver,servicios.panel.ver');

    // Paso 2: aprobación asistida, contacto y PDF del presupuesto (desde A3 y desde el detalle de A1)
    Route::middleware('permiso:servicios.solicitudes.ver,servicios.panel.ver')->group(function () {
        Route::post('/{id}/presupuesto/respuesta', [PanelServicioController::class, 'responderPresupuesto'])->whereNumber('id');
        Route::post('/{id}/contacto', [PanelServicioController::class, 'registrarContacto'])->whereNumber('id');
        Route::get('/{id}/presupuesto/pdf', [PanelServicioController::class, 'pdfPresupuesto'])->whereNumber('id');
    });

    Route::middleware('permiso:servicios.panel.ver')->group(function () {
        Route::get('/resumen', [PanelServicioController::class, 'resumen']);
        Route::get('/config', [PanelServicioController::class, 'config']);
        Route::get('/', [PanelServicioController::class, 'index']);
        Route::post('/{id}/reasignar', [PanelServicioController::class, 'reasignar'])->whereNumber('id');
        Route::get('/{id}/entrega', [PanelServicioController::class, 'entregaConfig'])->whereNumber('id');
        Route::post('/{id}/entrega', [PanelServicioController::class, 'entregar'])->whereNumber('id');
    });

    // Cancelación hasta antes de LISTA (con devolución del equipo si está en el taller)
    Route::middleware('permiso:servicios.solicitudes.cancelar')->group(function () {
        Route::get('/{id}/cancelacion', [PanelServicioController::class, 'cancelacionConfig'])->whereNumber('id');
        Route::post('/{id}/cancelar', [PanelServicioController::class, 'cancelar'])->whereNumber('id');
    });
});

// Servicio técnico - Cobro del servicio. Ciclo comprobante -> factura -> cobro
// (igual que admin/pedidos). 'ANTICIPO' = VentaCab::TIPO_ANTICIPO.
Route::prefix('admin/servicios/cobros')->middleware('auth:api')->group(function () {
    // Literales antes de {id}
    Route::get('/config', [CobroServicioController::class, 'config'])
        ->middleware('permiso:servicios.cobros.ver,servicios.panel.ver,servicios.solicitudes.ver');
    Route::get('/', [CobroServicioController::class, 'index'])
        ->middleware('permiso:servicios.cobros.ver');

    // Créditos de servicio en curso (bloque de la bandeja: no tienen pagos declarados)
    Route::get('/creditos', [CreditoServicioAdminController::class, 'enCurso'])
        ->middleware('permiso:servicios.cobros.ver');

    // Crédito del servicio: consulta y carga de la solicitud en el local.
    Route::get('/{id}/credito', [CreditoServicioAdminController::class, 'show'])
        ->whereNumber('id')
        ->middleware('permiso:servicios.cobros.ver,servicios.panel.ver,servicios.solicitudes.ver');
    Route::post('/{id}/credito', [CreditoServicioAdminController::class, 'solicitar'])
        ->whereNumber('id')
        ->middleware(['permiso:servicios.cobros.confirmar,solicitudes-credito.gestionar', 'throttle:20,1']);

    // Lectura: sección "Pagos" y facturas (final y anticipo)
    Route::middleware('permiso:servicios.cobros.ver,servicios.panel.ver,servicios.solicitudes.ver')->group(function () {
        Route::get('/{id}', [CobroServicioController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/pagos/{pago}/comprobante', [CobroServicioController::class, 'comprobante'])
            ->whereNumber('id')->whereNumber('pago');

        Route::get('/{id}/facturacion', [FacturaServicioController::class, 'datosFiscales'])->whereNumber('id');

        Route::get('/{id}/factura', [FacturaServicioController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/factura/kude', [FacturaServicioController::class, 'kude'])->whereNumber('id');
        Route::get('/{id}/factura/xml', [FacturaServicioController::class, 'xml'])->whereNumber('id');

        Route::get('/{id}/anticipo/factura', [FacturaServicioController::class, 'show'])
            ->whereNumber('id')->defaults('tipo', 'ANTICIPO');
        Route::get('/{id}/anticipo/factura/kude', [FacturaServicioController::class, 'kude'])
            ->whereNumber('id')->defaults('tipo', 'ANTICIPO');
        Route::get('/{id}/anticipo/factura/xml', [FacturaServicioController::class, 'xml'])
            ->whereNumber('id')->defaults('tipo', 'ANTICIPO');
    });

    // 1. Comprobante: validar no mueve dinero (mismo permiso que pedidos, decisión 14-b)
    Route::middleware('permiso:pedidos.pago.verificar')->group(function () {
        Route::post('/{id}/pagos/{pago}/comprobante/validar', [CobroServicioController::class, 'validarComprobante'])
            ->whereNumber('id')->whereNumber('pago');
        Route::post('/{id}/pagos/{pago}/rechazar', [CobroServicioController::class, 'rechazar'])
            ->whereNumber('id')->whereNumber('pago');
         // Cheque: mismo permiso que en pedidos
        Route::put('/{id}/pagos/{pago}/cheque', [CobroServicioController::class, 'actualizarCheque'])
            ->whereNumber('id')->whereNumber('pago');
        Route::post('/{id}/pagos/{pago}/cheque/descartar', [CobroServicioController::class, 'descartarCheque'])
            ->whereNumber('id')->whereNumber('pago');
        Route::post('/{id}/pagos/{pago}/cheque/recibir', [CobroServicioController::class, 'recibirCheque'])
            ->whereNumber('id')->whereNumber('pago');
        Route::post('/{id}/pagos/{pago}/cheque/rechazar', [CobroServicioController::class, 'rechazarCheque'])
            ->whereNumber('id')->whereNumber('pago');
    });

    // 2 y 3. Facturas y cobro: cajero o verificador (coma = cualquiera).
    // La regla de sucursal para efectivo y mostrador la aplica el service.
    Route::middleware('permiso:servicios.cobros.confirmar,pedidos.pago.verificar')->group(function () {
        Route::post('/{id}/anticipo/factura/generar', [CobroServicioController::class, 'generarFacturaAnticipo'])
            ->whereNumber('id');
        Route::post('/{id}/factura/generar', [CobroServicioController::class, 'generarFactura'])
            ->whereNumber('id');
        Route::post('/{id}/pagos/{pago}/cobrar', [CobroServicioController::class, 'registrarCobro'])
            ->whereNumber('id')->whereNumber('pago');

        Route::put('/{id}/facturacion', [FacturaServicioController::class, 'guardarDatosFiscales'])->whereNumber('id');
    });

    // Mostrador: anticipo presencial y A5 (sin este permiso no se registran cobros, decisión 12-a)
    Route::middleware('permiso:servicios.cobros.confirmar')->group(function () {
        Route::post('/{id}/anticipo', [CobroServicioController::class, 'declararAnticipo'])->whereNumber('id');
        // A5: además exige el acceso al panel (dos middleware = se exigen los DOS permisos)
        Route::post('/{id}/cobrar-entregar', [CobroServicioController::class, 'cobrarYEntregar'])
            ->whereNumber('id')->middleware('permiso:servicios.panel.ver');
        Route::patch('/{id}/cobros/{cobro}/anular', [CobroServicioController::class, 'anularCobro'])
            ->whereNumber('id')->whereNumber('cobro');
    });

    // Acciones sobre las facturas: mismo criterio que facturas-venta
    Route::middleware('permiso:servicios.cobros.confirmar,facturas-venta.ver')->group(function () {
        Route::post('/{id}/factura/reintentar', [FacturaServicioController::class, 'reintentar'])
            ->whereNumber('id')->middleware('throttle:10,1');
        Route::post('/{id}/factura/reenviar', [FacturaServicioController::class, 'reenviar'])
            ->whereNumber('id')->middleware('throttle:5,1');
        Route::post('/{id}/anticipo/factura/reintentar', [FacturaServicioController::class, 'reintentar'])
            ->whereNumber('id')->defaults('tipo', 'ANTICIPO')->middleware('throttle:10,1');
        Route::post('/{id}/anticipo/factura/reenviar', [FacturaServicioController::class, 'reenviar'])
            ->whereNumber('id')->defaults('tipo', 'ANTICIPO')->middleware('throttle:5,1');
    });

        // Devolución del anticipo: NC (documento fiscal) y devolución del dinero (hecho de caja)
    Route::post('/{id}/anticipo/nota-credito', [AnticipoDevolucionController::class, 'acreditar'])
        ->whereNumber('id')->middleware('permiso:notas-credito-venta.ver');

    Route::post('/{id}/factura/anticipo/liberar', [AnticipoDevolucionController::class, 'liberar'])
        ->whereNumber('id')->middleware('permiso:notas-credito-venta.ver'); 
    Route::middleware('permiso:servicios.cobros.confirmar')->group(function () {
        Route::post('/{id}/anticipo/notas-credito/{nota}/devoluciones', [AnticipoDevolucionController::class, 'devolver'])
            ->whereNumber('id')->whereNumber('nota');
        Route::patch('/{id}/anticipo/devoluciones/{devolucion}/anular', [AnticipoDevolucionController::class, 'anular'])
            ->whereNumber('id')->whereNumber('devolucion');
    });

        // Anular una factura del servicio (FE rechazada o que nunca llegó): permite re-emitir
    Route::middleware('permiso:servicios.facturas.anular')->group(function () {
        Route::post('/{id}/factura/anular', [FacturaServicioController::class, 'anular'])->whereNumber('id');
        Route::post('/{id}/anticipo/factura/anular', [FacturaServicioController::class, 'anular'])
            ->whereNumber('id')->defaults('tipo', 'ANTICIPO');
    });
});

Route::prefix('admin/usuarios')->middleware('auth:api')->group(function () {
    Route::get('/catalogos', [UsuarioController::class, 'catalogos'])
        ->middleware('permiso:usuarios.ver');

    Route::get('/', [UsuarioController::class, 'index'])
        ->middleware('permiso:usuarios.ver');

    Route::get('/{usuario}', [UsuarioController::class, 'show'])
        ->middleware('permiso:usuarios.ver');

    Route::post('/', [UsuarioController::class, 'store'])
        ->middleware('permiso:usuarios.gestionar');

    Route::put('/{usuario}', [UsuarioController::class, 'update'])
        ->middleware('permiso:usuarios.gestionar');

    Route::patch('/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])
        ->middleware('permiso:usuarios.gestionar');
        
});

Route::prefix('admin/perfil')->middleware('auth:api')->group(function () {
    Route::get('/', [PerfilAdminController::class, 'show']);
    Route::post('/', [PerfilAdminController::class, 'update']);
    Route::patch('/password', [PerfilAdminController::class, 'actualizarPassword']);
});

// Rutas privadas del ecommerce (requieren sesión de Cliente).
// Van en grupo aparte del "tienda" público de arriba (home/sliders/producto)
// porque este sí necesita auth:api.
Route::group([
    'middleware' => ['auth:api'],
    'prefix' => 'tienda/perfil',
], function () {
    Route::get('/', [PerfilClienteController::class, 'show']);
    Route::post('/', [PerfilClienteController::class, 'update']);
    Route::patch('/password', [PerfilClienteController::class, 'actualizarPassword']);

    // Eliminación de la cuenta (derecho de supresión). Limitado: pide la contraseña.
    Route::get('/eliminacion', [PerfilClienteController::class, 'estadoEliminacion']);
    Route::delete('/', [PerfilClienteController::class, 'eliminarCuenta'])->middleware('throttle:5,1');

    Route::get('/direcciones/catalogos', [DireccionClienteController::class, 'catalogos']);
    Route::get('/direcciones', [DireccionClienteController::class, 'index']);
    Route::post('/direcciones', [DireccionClienteController::class, 'store']);
    Route::put('/direcciones/{id}', [DireccionClienteController::class, 'update']);
    Route::delete('/direcciones/{id}', [DireccionClienteController::class, 'destroy']);
    Route::patch('/direcciones/{id}/predeterminada', [DireccionClienteController::class, 'marcarPredeterminada']);

    
    Route::get('/dato-fiscal/verificar-propio', [DatoFiscalClienteController::class, 'verificarPropio']);
    Route::get('/dato-fiscal', [DatoFiscalClienteController::class, 'index']);
    Route::post('/dato-fiscal', [DatoFiscalClienteController::class, 'store']);
    Route::put('/dato-fiscal/{id}', [DatoFiscalClienteController::class, 'update']);
    Route::delete('/dato-fiscal/{id}', [DatoFiscalClienteController::class, 'destroy']);

});

// Bandeja de pedidos del Panel Admin (solo lectura en esta etapa).
// Orden obligatorio: literales antes de cualquier {id}.

Route::prefix('admin/pedidos')->middleware('auth:api')->group(function () {
    // Literales SIEMPRE antes de {pedido}
    Route::get('/config',          [PedidoController::class, 'config'])
        ->middleware('permiso:pedidos.ver');
    Route::get('/exportar',        [PedidoController::class, 'exportar'])
        ->middleware('permiso:pedidos.exportar');
    Route::get('/gestion/config',  [PedidoGestionController::class, 'config'])
        ->middleware('permiso:pedidos.ver');

    Route::get('/',                [PedidoController::class, 'index'])
        ->middleware('permiso:pedidos.ver');
    Route::get('/{pedido}',        [PedidoGestionController::class, 'show'])
        ->middleware('permiso:pedidos.ver');

    // Validar el comprobante no mueve plata: solo habilita el cobro.
    Route::post('/{pedido}/pagos/{pago}/comprobante/validar', [PedidoGestionController::class, 'validarComprobante'])
        ->middleware('permiso:pedidos.pago.verificar');

    // Generar la factura: acto fiscal, va antes de cualquier cobro.
    Route::post('/{pedido}/factura/generar', [PedidoGestionController::class, 'generarFactura'])
        ->middleware('permiso:pedidos.pago.verificar');

    // Cobrar mueve dinero y stock: mismo permiso, accion separada.
    Route::post('/{pedido}/pagos/{pago}/cobrar',    [PedidoGestionController::class, 'registrarCobro'])
        ->middleware('permiso:pedidos.pago.verificar');
    Route::post('/{pedido}/pagos/{pago}/rechazar',  [PedidoGestionController::class, 'rechazarPago'])
        ->middleware('permiso:pedidos.pago.verificar');

    Route::patch('/{pedido}/estado', [PedidoGestionController::class, 'cambiarEstado'])
        ->middleware('permiso:pedidos.gestionar');

    Route::get('/{pedido}/factura', [PedidoGestionController::class, 'factura'])
    ->middleware('permiso:pedidos.ver');

    Route::post('/{pedido}/factura/reenviar', [PedidoGestionController::class, 'reenviarFactura'])
        ->middleware(['permiso:pedidos.gestionar', 'throttle:5,1']);

    Route::get('/{pedido}/factura/kude', [PedidoGestionController::class, 'kudeFactura'])
        ->middleware('permiso:pedidos.gestionar');

    Route::get('/{pedido}/pagos/{pago}/comprobante', [PedidoGestionController::class, 'comprobante'])
    ->middleware('permiso:pedidos.ver');

        // Cheque: mismo permiso que la verificación de pagos. Recibir mueve
    // stock, así que no es un permiso más laxo que cobrar.
    Route::put('/{pedido}/pagos/{pago}/cheque', [PedidoGestionController::class, 'actualizarCheque'])
        ->middleware('permiso:pedidos.pago.verificar');

    Route::post('/{pedido}/pagos/{pago}/cheque/descartar', [PedidoGestionController::class, 'descartarCheque'])
        ->middleware('permiso:pedidos.pago.verificar');

    Route::post('/{pedido}/pagos/{pago}/cheque/recibir', [PedidoGestionController::class, 'recibirCheque'])
        ->middleware('permiso:pedidos.pago.verificar');

    Route::post('/{pedido}/pagos/{pago}/cheque/rechazar', [PedidoGestionController::class, 'rechazarCheque'])
        ->middleware('permiso:pedidos.pago.verificar');
});


// Facturas de Venta del Panel Admin. Sin store(): la factura la emite
// el backend al cobrar o entregar el pedido, nunca el administrador.
Route::prefix('admin/facturas-venta')->middleware('auth:api')->group(function () {
    Route::get('/config', [VentaController::class, 'config'])
        ->middleware('permiso:facturas-venta.ver');

    Route::get('/', [VentaController::class, 'index'])
        ->middleware('permiso:facturas-venta.ver');

    Route::get('/{id}', [VentaController::class, 'show'])
        ->middleware('permiso:facturas-venta.ver');

    Route::patch('/{id}/anular', [VentaController::class, 'anular'])
        ->middleware('permiso:facturas-venta.ver');

        Route::get('/{id}/fe/kude', [VentaController::class, 'kude'])
        ->middleware('permiso:facturas-venta.ver');

    Route::get('/{id}/fe/xml', [VentaController::class, 'xml'])
        ->middleware('permiso:facturas-venta.ver');

    Route::post('/{id}/fe/reintentar', [VentaController::class, 'reintentarFe'])
        ->middleware(['permiso:facturas-venta.ver', 'throttle:10,1']);
    
    // Atajo de consulta y creación desde el detalle de la factura. Las NC
    // no se guardan acá: viven en su propio módulo.
    Route::get('/{id}/notas-credito/config', [NotaCreditoVentaController::class, 'configPorFactura'])
        ->middleware('permiso:notas-credito-venta.ver');

    Route::get('/{id}/notas-credito', [NotaCreditoVentaController::class, 'porFactura'])
        ->middleware('permiso:notas-credito-venta.ver');
        
});


// Notas de Crédito de Venta. Documento fiscal propio: se emite con el
// timbrado de la empresa y se anula, nunca se edita ni se borra.
Route::prefix('admin/notas-credito-venta')->middleware('auth:api')->group(function () {
    Route::get('/config', [NotaCreditoVentaController::class, 'config'])
        ->middleware('permiso:notas-credito-venta.ver');

    Route::get('/', [NotaCreditoVentaController::class, 'index'])
        ->middleware('permiso:notas-credito-venta.ver');

    // ---------- Nota de crédito electrónica ----------
    // Antes de /{id}: si fueran después, "/{id}" capturaría igual porque es
    // GET con un solo segmento, pero mantener las rutas específicas arriba
    // es la convención segura.
    Route::get('/{id}/fe/kude', [NotaCreditoVentaController::class, 'kude'])
        ->middleware('permiso:notas-credito-venta.ver');

    Route::get('/{id}/fe/xml', [NotaCreditoVentaController::class, 'xml'])
        ->middleware('permiso:notas-credito-venta.ver');

    Route::post('/{id}/fe/reintentar', [NotaCreditoVentaController::class, 'reintentarFe'])
        ->middleware(['permiso:notas-credito-venta.ver', 'throttle:10,1']);

    Route::get('/{id}', [NotaCreditoVentaController::class, 'show'])
        ->middleware('permiso:notas-credito-venta.ver');

    Route::post('/', [NotaCreditoVentaController::class, 'store'])
        ->middleware('permiso:notas-credito-venta.ver');

    Route::patch('/{id}/anular', [NotaCreditoVentaController::class, 'anular'])
        ->middleware('permiso:notas-credito-venta.ver');
});
    /*
|--------------------------------------------------------------------------
| Gestion de Solicitudes de Credito — Panel Admin
|--------------------------------------------------------------------------
| Orden obligatorio: config -> rutas con subrecurso -> {id}. Si {id}
| fuera primero, Laravel intentaria castear "config" como un scr_id.
|
| 'ver' alcanza para la bandeja y el detalle; toda escritura exige
| 'gestionar'. Los dos middleware se declaran por ruta y no por grupo
| porque los del grupo se acumulan (AND) y bloquearian al perfil que
| solo tiene 'ver'.
*/
Route::prefix('admin/credito/solicitudes')->middleware('auth:api')->group(function () {

    Route::get('/config', [SolicitudCreditoAdminController::class, 'config'])
        ->middleware('permiso:solicitudes-credito.ver');

    Route::get('/', [SolicitudCreditoAdminController::class, 'index'])
        ->middleware('permiso:solicitudes-credito.ver');

    // --- Subrecurso: lineas de la compra ---
    Route::get('/{id}/detalle/{detalle}/planes', [SolicitudCreditoAdminController::class, 'planes'])
        ->whereNumber(['id', 'detalle'])
        ->middleware('permiso:solicitudes-credito.ver');

    Route::patch('/{id}/detalle/{detalle}/plan', [SolicitudCreditoAdminController::class, 'cambiarPlan'])
        ->whereNumber(['id', 'detalle'])
        ->middleware('permiso:solicitudes-credito.gestionar');

    // --- Acciones sobre la cabecera ---
    Route::patch('/{id}/evaluar', [SolicitudCreditoAdminController::class, 'tomar'])
        ->whereNumber('id')
        ->middleware('permiso:solicitudes-credito.gestionar');

    Route::put('/{id}/observaciones', [SolicitudCreditoAdminController::class, 'observaciones'])
        ->whereNumber('id')
        ->middleware('permiso:solicitudes-credito.gestionar');

    Route::put('/{id}/cronograma', [SolicitudCreditoAdminController::class, 'cronograma'])
        ->whereNumber('id')
        ->middleware('permiso:solicitudes-credito.gestionar');

    // Crédito de servicio técnico: respuesta del cliente firmada en el local.
    Route::post('/{id}/aceptar-mostrador', [CreditoServicioAdminController::class, 'aceptar'])
        ->whereNumber('id')
        ->middleware('permiso:servicios.cobros.confirmar,solicitudes-credito.gestionar');
    Route::post('/{id}/rechazar-mostrador', [CreditoServicioAdminController::class, 'rechazar'])
        ->whereNumber('id')
        ->middleware('permiso:servicios.cobros.confirmar,solicitudes-credito.gestionar');

    Route::post('/{id}/decision', [SolicitudCreditoAdminController::class, 'decidir'])
            ->whereNumber('id')
            ->middleware(['permiso:solicitudes-credito.gestionar', 'throttle:30,1']);

        // Siempre al final: captura cualquier id numerico.
        Route::get('/{id}', [SolicitudCreditoAdminController::class, 'show'])
            ->whereNumber('id')
            ->middleware('permiso:solicitudes-credito.ver');
    });

/*
|--------------------------------------------------------------------------
| Crédito de servicio técnico — planes de cuotas y catálogos del formulario
|--------------------------------------------------------------------------
*/
Route::prefix('admin/credito')->middleware('auth:api')->group(function () {
    Route::get('/planes-servicio', [PlanCuotaServicioController::class, 'index'])
        ->middleware('permiso:planes-credito-servicio.gestionar,servicios.cobros.confirmar,solicitudes-credito.gestionar');
    Route::post('/planes-servicio', [PlanCuotaServicioController::class, 'store'])
        ->middleware('permiso:planes-credito-servicio.gestionar');
    Route::put('/planes-servicio/{id}', [PlanCuotaServicioController::class, 'update'])
        ->whereNumber('id')
        ->middleware('permiso:planes-credito-servicio.gestionar');

    Route::get('/catalogos-solicitud', [CreditoServicioAdminController::class, 'catalogos'])
        ->middleware('permiso:servicios.cobros.confirmar,solicitudes-credito.gestionar');
});

/*
|--------------------------------------------------------------------------
| Cuentas a Cobrar — Panel Admin
|--------------------------------------------------------------------------
| Cartera de ventas a crédito y gestión del cobro de cada cuenta.
|
| Orden obligatorio: config y subrecursos ANTES de /{venta}, porque si no
| Laravel intentaría castear "config", "medios" o "recibos" como un ven_id.
|
| 'ver' alcanza para la cartera, el detalle y mirar el comprobante.
| Verificar la evidencia, emitir el recibo y registrar o anular el cobro
| exigen 'cobrar': quien decide sobre la plata es el mismo rol que la
| recibe (mismo criterio que servicios.cobros.confirmar).
*/
Route::prefix('admin/cuentas-por-cobrar')->middleware('auth:api')->group(function () {

    Route::get('/config', [CuentaPorCobrarController::class, 'config'])
        ->middleware('permiso:cuentas-por-cobrar.ver');

    Route::get('/gestion/config', [CuentaPorCobrarController::class, 'configGestion'])
        ->middleware('permiso:cuentas-por-cobrar.ver');

    Route::get('/', [CuentaPorCobrarController::class, 'index'])
        ->middleware('permiso:cuentas-por-cobrar.ver');

    // ----- Tarjeta Comprobante y Recepción de Cheque -----
    Route::get('/medios/{medio}/comprobante', [CuentaPorCobrarController::class, 'comprobante'])
        ->whereNumber('medio')
        ->middleware('permiso:cuentas-por-cobrar.ver');

    Route::post('/medios/{medio}/comprobante/validar', [CuentaPorCobrarController::class, 'validarComprobante'])
        ->whereNumber('medio')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:60,1']);

    Route::post('/medios/{medio}/rechazar', [CuentaPorCobrarController::class, 'rechazarPago'])
        ->whereNumber('medio')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:60,1']);

    Route::post('/medios/{medio}/cheque/recibir', [CuentaPorCobrarController::class, 'recibirCheque'])
        ->whereNumber('medio')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:60,1']);

    Route::post('/medios/{medio}/cheque/rechazar', [CuentaPorCobrarController::class, 'rechazarCheque'])
        ->whereNumber('medio')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:60,1']);

    // ----- Tarjeta Recibo y tarjeta Pago -----
    // Las cuotas viajan en el cuerpo, no en la URL: un recibo puede cubrir varias.
    Route::post('/recibos/generar', [CuentaPorCobrarController::class, 'generarRecibo'])
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:30,1']);

    Route::post('/recibos/{recibo}/cobrar', [CuentaPorCobrarController::class, 'registrarCobro'])
        ->whereNumber('recibo')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:30,1']);

    // Antes solo pedían sesión: cualquier usuario (incluso un cliente de la
    // tienda) descargaba o reenviaba el recibo de otro cambiando el número.
    Route::get('recibos/{recibo}/pdf', [CuentaPorCobrarController::class, 'reciboPdf'])
        ->whereNumber('recibo')
        ->middleware('permiso:cuentas-por-cobrar.ver');
    Route::post('recibos/{recibo}/reenviar', [CuentaPorCobrarController::class, 'reenviarRecibo'])
        ->whereNumber('recibo')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:30,1']);

    Route::patch('/recibos/{recibo}/anular', [CuentaPorCobrarController::class, 'anularCobro'])
        ->whereNumber('recibo')
        ->middleware(['permiso:cuentas-por-cobrar.cobrar', 'throttle:30,1']);

    // [Ver Factura] de la tarjeta Factura a crédito.
    Route::get('/{venta}/factura', [CuentaPorCobrarController::class, 'facturaPdf'])
        ->whereNumber('venta')
        ->middleware('permiso:cuentas-por-cobrar.ver');

    // Siempre al final: captura cualquier id numérico.
    Route::get('/{venta}', [CuentaPorCobrarController::class, 'show'])
        ->whereNumber('venta')
        ->middleware('permiso:cuentas-por-cobrar.ver');
});

/*
|--------------------------------------------------------------------------
| Gestión básica de caja (RF-035)
|--------------------------------------------------------------------------
|
| Apertura, arqueo y cierre del turno. Los cobros no se registran acá:
| entran solos al turno cuando se confirman en pedidos, servicio técnico o
| cuentas a cobrar. 'ver' alcanza para el estado y el historial; abrir,
| arquear y cerrar exigen 'operar'.
*/
Route::prefix('admin/caja')->middleware('auth:api')->group(function () {
    Route::get('/estado', [CajaController::class, 'estado'])
        ->middleware('permiso:caja.ver,caja.operar');

    Route::get('/aperturas', [CajaController::class, 'index'])
        ->middleware('permiso:caja.ver');

    Route::get('/aperturas/{id}', [CajaController::class, 'show'])
        ->whereNumber('id')
        ->middleware('permiso:caja.ver');

    Route::post('/abrir', [CajaController::class, 'abrir'])
        ->middleware(['permiso:caja.operar', 'throttle:30,1']);

    Route::post('/aperturas/{id}/arqueo', [CajaController::class, 'arquear'])
        ->whereNumber('id')
        ->middleware(['permiso:caja.operar', 'throttle:30,1']);

    Route::post('/aperturas/{id}/cerrar', [CajaController::class, 'cerrar'])
        ->whereNumber('id')
        ->middleware(['permiso:caja.operar', 'throttle:30,1']);
});

/*
|--------------------------------------------------------------------------
| Módulo de Métricas y Reportes
|--------------------------------------------------------------------------
| Grupo propio (no dentro del admin con 'permiso:dashboard.ver') porque cada
| bloque exige su permiso específico. 'config' alimenta los combos de
| filtros y basta con tener acceso a cualquier reporte.
*/
Route::prefix('admin')->middleware('auth:api')->group(function () {

    Route::get('reportes/config', [ReporteConfigController::class, 'config'])
        ->middleware('permiso:metricas.dashboard.ver,reportes.ventas.ver,reportes.compras.ver,'
            . 'reportes.inventario.ver,reportes.servicio.ver,reportes.clientes.ver,'
            . 'reportes.promociones.ver,reportes.chatbot.ver,reportes.comportamiento.ver');

    // --- Paso 3: métricas del dashboard ---
    Route::prefix('metricas/dashboard')
        ->middleware('permiso:metricas.dashboard.ver')
        ->controller(DashboardController::class)
        ->group(function () {
            Route::get('resumen', 'resumen');
            Route::get('ventas-compras', 'ventasCompras');
            Route::get('distribucion', 'distribucion');
            Route::get('tablas', 'tablas');
        });
        
    // --- Reportes ---
    Route::prefix('reportes/ventas')
        ->middleware('permiso:reportes.ventas.ver')
        ->controller(ReporteVentasController::class)
        ->group(function () {
            Route::get('periodo', 'periodo');
            Route::get('productos', 'productos');
            Route::get('agrupado', 'agrupado');
            Route::get('metodos-pago', 'metodosPago');
            Route::get('ubicacion', 'ubicacion');
			
			Route::get('{vista}/exportar', [ReporteExportacionController::class, 'ventas'])
                ->whereIn('vista', ['periodo', 'productos', 'agrupado', 'metodos-pago', 'ubicacion']);
        });

    Route::prefix('reportes/inventario')
        ->middleware('permiso:reportes.inventario.ver')
        ->controller(ReporteInventarioController::class)
        ->group(function () {
            Route::get('valorizado', 'valorizado');
            Route::get('critico', 'critico');
            Route::get('sin-movimiento', 'sinMovimiento');
            Route::get('margen', 'margen');
			
			Route::get('{vista}/exportar', [ReporteExportacionController::class, 'inventario'])
                ->whereIn('vista', ['valorizado', 'critico', 'sin-movimiento', 'margen']);
        });

    // --- Gestión inteligente de inventario ---
    Route::prefix('inventario-inteligente')
        ->name('inventario-inteligente.')
        ->controller(InventarioInteligenteController::class)
        ->group(function () {
            Route::middleware('permiso:inventario-inteligente.ver')->group(function () {
                Route::get('resumen', 'resumen');
                Route::get('notificaciones', 'notificaciones');
                Route::get('alertas', 'alertas');
                Route::get('productos/{id}/pronostico', 'pronostico')->whereNumber('id');
                Route::get('metricas', 'metricas');
                Route::get('config', 'config');
                Route::post('insights', 'insights')->middleware('throttle:10,1');
            });

            Route::middleware('permiso:inventario-inteligente.gestionar')->group(function () {
                Route::patch('alertas/{id}/atender', 'atender')->whereNumber('id')->name('atender');
                Route::patch('alertas/{id}/descartar', 'descartar')->whereNumber('id')->name('descartar');
                Route::patch('productos/{id}/lead-time', 'leadTime')->whereNumber('id');
                Route::put('config', 'actualizarConfig');
                Route::post('recalcular', 'recalcular')->middleware('throttle:3,1');
            });
        });

    // --- Reporte de compras ---
    Route::prefix('reportes/compras')
        ->middleware('permiso:reportes.compras.ver')
        ->group(function () {
            Route::get('proveedores', [ReporteComprasController::class, 'proveedores']);
            Route::get('cxp-vencidas', [ReporteComprasController::class, 'vencidas']);
            Route::get('cxp-por-vencer', [ReporteComprasController::class, 'porVencer']);

            Route::get('{vista}/exportar', [ReporteExportacionController::class, 'compras'])
                ->where('vista', 'proveedores|cxp-vencidas|cxp-por-vencer');
        });
    
    // --- Reporte de servicio técnico ---
    Route::prefix('reportes/servicio')
        ->middleware('permiso:reportes.servicio.ver')
        ->group(function () {
            Route::get('estados', [ReporteServicioController::class, 'estados']);
            Route::get('tecnicos', [ReporteServicioController::class, 'tecnicos']);
            Route::get('tiempos', [ReporteServicioController::class, 'tiempos']);
            Route::get('fallas', [ReporteServicioController::class, 'fallas']);
            Route::get('presupuestos', [ReporteServicioController::class, 'presupuestos']);

            Route::get('{vista}/exportar', [ReporteExportacionController::class, 'servicio'])
                ->where('vista', 'estados|tecnicos|tiempos|fallas|presupuestos');
            
            Route::get('diagnostico-ia', [ReporteServicioController::class, 'diagnosticoIa']);
             Route::get('clasificacion', [ReporteServicioController::class, 'clasificacion']);   // Punto 7
        });

   // --- Reporte de clientes ---
    Route::prefix('reportes/clientes')
        ->middleware('permiso:reportes.clientes.ver')
        ->group(function () {
            Route::get('top', [ReporteClientesController::class, 'top']);
            Route::get('nuevos', [ReporteClientesController::class, 'nuevos']);
            Route::get('inactivos', [ReporteClientesController::class, 'inactivos']);

            Route::get('{vista}/exportar', [ReporteExportacionController::class, 'clientes'])
                ->where('vista', 'top|nuevos|inactivos');
        });

    // --- Reporte de promociones ---
    Route::prefix('reportes/promociones')
        ->middleware('permiso:reportes.promociones.ver')
        ->group(function () {
            Route::get('cupones', [ReportePromocionesController::class, 'cupones']);
            Route::get('campanas', [ReportePromocionesController::class, 'campanas']);

            Route::get('{vista}/exportar', [ReporteExportacionController::class, 'promociones'])
                ->where('vista', 'cupones|campanas');
        });

    // --- Análisis de comportamiento de clientes ---
    Route::prefix('reportes/comportamiento')
        ->middleware('permiso:reportes.comportamiento.ver')
        ->controller(ReporteComportamientoController::class)
        ->group(function () {
            Route::get('busquedas', 'busquedas');
            Route::get('sin-resultados', 'sinResultados');
            Route::get('productos-buscados', 'productosBuscados');
            Route::get('franja-horaria', 'franjaHoraria');
            Route::get('comprados-juntos', 'compradosJuntos');
            Route::get('recompra', 'recompra');
            Route::get('modalidades', 'modalidades');
            Route::get('embudo', 'embudo');
            Route::get('carritos-abandonados', 'carritosAbandonados');
            Route::get('segmentos', 'segmentos');
            Route::get('clientes', 'buscarClientes')->middleware('throttle:60,1');
            Route::get('clientes/{cliente}', 'perfil')->whereNumber('cliente');
            Route::post('insights', 'generarInsights')->middleware('throttle:10,1');
        });
        
     // --- Reporte del asistente virtual ---
    Route::prefix('reportes/chatbot')
        ->middleware('permiso:reportes.chatbot.ver')
        ->group(function () {
            Route::get('periodo', [ReporteChatbotController::class, 'periodo']);
            Route::get('temas', [ReporteChatbotController::class, 'temas']);
            Route::get('preguntas', [ReporteChatbotController::class, 'preguntas']);
            Route::get('sin-respuesta', [ReporteChatbotController::class, 'sinRespuesta']);

            Route::get('{vista}/exportar', [ReporteExportacionController::class, 'chatbot'])
                ->where('vista', 'periodo|temas|preguntas|sin-respuesta');
        });

});


Route::get('publicaciones', [PublicacionWebController::class, 'index']);

// Categorías y marcas: la lectura sigue siendo pública (catálogo), pero
// crear, editar, borrar y subir imágenes exigen sesión del panel y permiso.
// Antes estas rutas estaban fuera de todo grupo y cualquiera en internet
// podía modificarlas sin iniciar sesión.
Route::apiResource('categorias', categorieController::class)->only(['index', 'show']);
Route::middleware(['auth:api', 'permiso:categorias.ver,categorias.gestionar'])->group(function () {
    Route::apiResource('categorias', categorieController::class)->except(['index', 'show']);
    Route::post('categorias/{id}/imagen', [categorieController::class, 'subirImagen']);
    Route::delete('categorias/{id}/imagen', [categorieController::class, 'eliminarImagen']);
});

Route::get('marcas/select', [MarcaController::class, 'select']);
Route::apiResource('marcas', MarcaController::class)->only(['index', 'show']);
Route::middleware(['auth:api', 'permiso:marcas.ver,marcas.gestionar'])->group(function () {
    Route::patch('marcas/{id}/estado', [MarcaController::class, 'toggleEstado']);
    Route::apiResource('marcas', MarcaController::class)->except(['index', 'show']);
});