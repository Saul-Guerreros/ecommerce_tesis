import { Routes } from '@angular/router';
import { HomeComponent } from './pages/home/home.component';
import { suthGuard } from './pages/auth/service/suth.guard';
// --- Checkout ---

// --- Solicitud de Crédito (continúa el flujo del Carrito a Crédito) ---
import { sinSolicitudEnCursoGuard } from './pages/solicitud-credito/guard/sin-solicitud-en-curso.guard';
import { carritoCreditoNoVacioGuard } from './pages/solicitud-credito/guard/carrito-credito-no-vacio.guard';


export const routes: Routes = [
    {
        path: 'terminos-y-condiciones',
        loadComponent: () =>
            import('./pages/legal/terminos/terminos.component').then((m) => m.TerminosComponent),
        title: 'Términos y Condiciones | Z Informática',
    },

    
    {
        path: 'como-comprar',
        loadComponent: () =>
            import('./pages/legal/como-comprar/como-comprar.component').then((m) => m.ComoComprarComponent),
        title: 'Cómo comprar | Z Informática',
    },
    
    {
        path: 'garantia',
        loadComponent: () =>
            import('./pages/legal/garantia/garantia.component').then((m) => m.GarantiaComponent),
        title: 'Garantía | Z Informática',
    },
    
   
    {
        path: 'preguntas-frecuentes',
        loadComponent: () =>
            import('./pages/legal/preguntas-frecuentes/preguntas-frecuentes.component').then((m) => m.PreguntasFrecuentesComponent),
        title: 'Preguntas frecuentes | Z Informática',
    },

    {
        path: 'politica-de-privacidad',
        loadComponent: () =>
            import('./pages/legal/privacidad/privacidad.component').then((m) => m.PrivacidadComponent),
        title: 'Política de Privacidad | Z Informática',
    },
    {
        path: 'sobre-nosotros',
        loadComponent: () =>
            import('./pages/institucional/sobre-nosotros/sobre-nosotros.component').then((m) => m.SobreNosotrosComponent),
        title: 'Sobre nosotros | Z Informática',
    },
    {
        path: 'contacto',
        loadComponent: () =>
            import('./pages/institucional/contacto/contacto.component').then((m) => m.ContactoComponent),
        title: 'Contacto | Z Informática',
    },
    {
        path: '',
        data: { descripcion: 'Notebooks, componentes, periféricos y servicio técnico. Ofertas, cuotas y retiro en sucursal en Z Informática.' },
        component: HomeComponent
    },
    {
        path: 'login',
        title: 'Iniciar sesión',
        data: { noindex: true },
        loadComponent: () => import('./pages/auth/login/login.component').then((m) => m.LoginComponent)
    },
    {
        path: 'register',
        title: 'Crear cuenta',
        data: { noindex: true },
        loadComponent: () => import('./pages/auth/register/register.component').then((m) => m.RegisterComponent)
    },
    {
        path: 'vincular-cuenta',
        title: 'Vincular cuenta',
        data: { noindex: true },
        loadComponent: () => import('./pages/auth/vincular-cuenta/vincular-cuenta.component').then((m) => m.VincularCuentaComponent)
    },
    {
        path: 'cambiar-credenciales',
        title: 'Recuperar contraseña',
        data: { noindex: true },
        loadComponent: () => import('./pages/auth/forgot-password/forgot-password.component').then((m) => m.ForgotPasswordComponent)
    },
    {
        path: 'producto/:slug',
        title: 'Producto',
        loadComponent: () => import('./pages/producto-detalle/producto-detalle.component').then((m) => m.ProductoDetalleComponent)
    },
    {
        path: 'perfil-del-cliente',
        title: 'Mi perfil',
        data: { noindex: true },
        loadComponent: () => import('./pages/perfil-cliente/perfil-cliente.component').then((m) => m.PerfilClienteComponent),
        canActivate: [suthGuard]
    },
    {
        path: 'productos-busqueda',
        title: 'Productos',
        data: { descripcion: 'Buscá notebooks, componentes y periféricos por categoría, marca y precio en Z Informática.' },
        loadComponent: () => import('./pages/productos-busqueda/productos-busqueda.component').then((m) => m.ProductosBusquedaComponent)
    },
    {
        path: 'carrito-de-compra',
        title: 'Carrito de compra',
        data: { noindex: true },
        loadComponent: () => import('./pages/carrito/carrito.component').then((m) => m.CarritoComponent)
    },
    // --- Favoritos: pública (los invitados guardan en su navegador). ---
    {
        path: 'favoritos',
        data: { noindex: true },
        loadComponent: () =>
            import('./pages/favoritos/favoritos.component').then((m) => m.FavoritosComponent),
        title: 'Mis favoritos | Z Informática',
    },
    // --- Comparador de productos (público, sin sesión) ---
    {
        path: 'comparar-productos',
        data: { noindex: true },
        loadComponent: () => import('./pages/comparador/comparador.component').then((m) => m.ComparadorComponent),
        title: 'Comparar productos | Z Informática',
    },
    // Compatibilidad: los enlaces viejos (/compare-product) siguen funcionando.
    { path: 'compare-product', redirectTo: 'comparar-productos', pathMatch: 'full' },

    // --- Checkout por pasos. Exige sesión. ---
    //
    // El paso 3 lleva el número de pedido en la ruta porque, a diferencia
    // de los dos anteriores, ya no opera sobre un borrador: el pedido
    // existe y tiene stock reservado. Eso hace la pantalla reanudable.
    {
        path: 'proceso-de-pago',
        title: 'Finalizar compra',
        data: { noindex: true },
        loadComponent: () => import('./pages/checkout/checkout.component').then((m) => m.CheckoutComponent),
        canActivate: [suthGuard],
        canActivateChild: [suthGuard],
        children: [
            { path: '', pathMatch: 'full', redirectTo: 'entrega' },
            { path: 'entrega', loadComponent: () => import('./pages/checkout/paso-entrega/paso-entrega.component').then((m) => m.PasoEntregaComponent) },
            { path: 'facturacion', loadComponent: () => import('./pages/checkout/paso-facturacion/paso-facturacion.component').then((m) => m.PasoFacturacionComponent) },
            { path: 'pago/:numero', loadComponent: () => import('./pages/checkout/paso-pago/paso-pago.component').then((m) => m.PasoPagoComponent) },
        ],
    },

    // --- Checkout de una solicitud de crédito aceptada (etapa D). Exige sesión. ---
    {
        path: 'checkout-credito/:id',
        data: { noindex: true },
        loadComponent: () => import('./pages/checkout-credito/checkout-credito.component').then((m) => m.CheckoutCreditoComponent),
        canActivate: [suthGuard],
        canActivateChild: [suthGuard],
        title: 'Finalizar pedido a crédito | Z Informática',
        children: [
            { path: '', pathMatch: 'full', redirectTo: 'entrega' },
            { path: 'entrega', loadComponent: () => import('./pages/checkout-credito/paso-entrega-credito/paso-entrega-credito.component').then((m) => m.PasoEntregaCreditoComponent) },
            { path: 'facturacion', loadComponent: () => import('./pages/checkout-credito/paso-facturacion-credito/paso-facturacion-credito.component').then((m) => m.PasoFacturacionCreditoComponent) },
        ],
    },

    // Pantalla final (los 3 casos). Fuera del wizard: ya no es un paso del
    // checkout sino el estado del pedido, y sigue siendo válida siempre.
    {
        path: 'pedido-resultado/:numero',
        data: { noindex: true },
        loadComponent: () => import('./pages/pedido-resultado/pedido-resultado.component').then((m) => m.PedidoResultadoComponent),
        canActivate: [suthGuard],
        title: 'Tu pedido | Z Informática',
    },
    // Compatibilidad con el flujo anterior.
    { path: 'pedido-confirmado/:numero', redirectTo: 'pedido-resultado/:numero' },

    // --- Mis Pedidos ---
    {
        path: 'mis-pedidos',
        data: { noindex: true },
        loadComponent: () => import('./pages/mis-pedidos/mis-pedidos.component').then((m) => m.MisPedidosComponent),
        canActivate: [suthGuard],
        title: 'Mis pedidos | Z Informática',
    },
    {
        path: 'mis-pedidos/:numero',
        data: { noindex: true },
        loadComponent: () => import('./pages/pedido-detalle/pedido-detalle.component').then((m) => m.PedidoDetalleComponent),
        canActivate: [suthGuard],
        title: 'Detalle del pedido | Z Informática',
    },

    // --- Solicitud de Crédito: wizard de 4 pasos. ---
    {
        path: 'solicitar-credito',
        title: 'Solicitar crédito',
        data: { noindex: true },
        loadComponent: () => import('./pages/solicitud-credito/solicitud-credito.component').then((m) => m.SolicitudCreditoComponent),
        canActivate: [suthGuard, carritoCreditoNoVacioGuard, sinSolicitudEnCursoGuard],
        canActivateChild: [suthGuard],
        children: [
            { path: '', pathMatch: 'full', redirectTo: 'personal' },
            { path: 'personal', loadComponent: () => import('./pages/solicitud-credito/paso-personal/paso-personal.component').then((m) => m.PasoPersonalComponent) },
            { path: 'laboral', loadComponent: () => import('./pages/solicitud-credito/paso-laboral/paso-laboral.component').then((m) => m.PasoLaboralComponent) },
            { path: 'referencias', loadComponent: () => import('./pages/solicitud-credito/paso-referencias/paso-referencias.component').then((m) => m.PasoReferenciasComponent) },
            { path: 'confirmacion', loadComponent: () => import('./pages/solicitud-credito/paso-confirmacion-credito/paso-confirmacion-credito.component').then((m) => m.PasoConfirmacionCreditoComponent) },
        ],
    },
    {
        path: 'solicitud-enviada/:numero',
        title: 'Solicitud enviada',
        data: { noindex: true },
        loadComponent: () => import('./pages/solicitud-enviada/solicitud-enviada.component').then((m) => m.SolicitudEnviadaComponent),
        canActivate: [suthGuard],
    },
    {
        path: 'mis-solicitudes-credito',
        title: 'Mis solicitudes de crédito',
        data: { noindex: true },
        loadComponent: () => import('./pages/mis-solicitudes-credito/mis-solicitudes-credito.component').then((m) => m.MisSolicitudesCreditoComponent),
        canActivate: [suthGuard],
    },
    {
        path: 'mis-solicitudes-credito/:id',
        data: { noindex: true },
        loadComponent: () => import('./pages/solicitud-credito-detalle/solicitud-credito-detalle.component').then((m) => m.SolicitudCreditoDetalleComponent),
        canActivate: [suthGuard],
        title: 'Detalle de la solicitud de crédito | Z Informática',
    },
        // --- Mis Cuotas: sección propia, hermana de Mis Pedidos y Mis
    // Solicitudes de Crédito. El cronograma salió del detalle del pedido:
    // un pedido y una cuota ya no son la misma pantalla. ---
    {
        path: 'mis-cuotas',
        data: { noindex: true },
        loadComponent: () =>
            import('./pages/mis-cuotas/mis-cuotas.component').then((m) => m.MisCuotasComponent),
        canActivate: [suthGuard],
        title: 'Mis cuotas | Z Informática',
    },
    {
        path: 'mis-cuotas/:numero',
        data: { noindex: true },
        loadComponent: () =>
            import('./pages/mis-cuotas/cuota-detalle/cuota-detalle.component')
                .then((m) => m.CuotaDetalleComponent),
        canActivate: [suthGuard],
        title: 'Detalle de cuotas | Z Informática',
    },
        {
        path: 'mis-cuotas/:numero/pagar',
        data: { noindex: true },
        loadComponent: () =>
            import('./pages/mis-cuotas/pago-cuotas/pago-cuotas.component')
                .then((m) => m.PagoCuotasComponent),
        canActivate: [suthGuard],
        title: 'Pagar cuotas | Z Informática',
    },
    {
        path: 'mis-cuotas/:numero/pago/:cpaId',
        data: { noindex: true },
        loadComponent: () =>
            import('./pages/mis-cuotas/pago-resultado/pago-cuota-resultado.component')
                .then((m) => m.PagoCuotaResultadoComponent),
        canActivate: [suthGuard],
        title: 'Pago de cuotas | Z Informática',
    },
	{
        path: 'servicio-tecnico',
        data: { descripcion: 'Reparación y mantenimiento de notebooks y PC. Pedí un diagnóstico y seguí el estado de tu equipo online.' },
        loadComponent: () => import('./pages/servicio-tecnico/landing/servicio-landing.component').then(m => m.ServicioLandingComponent),
        title: 'Servicio técnico | Z Informática',
    },
    {
        path: 'servicio-tecnico/solicitar',
        data: { noindex: true },
        loadComponent: () => import('./pages/servicio-tecnico/solicitud/solicitud-servicio.component').then(m => m.SolicitudServicioComponent),
        canActivate: [suthGuard],
        title: 'Solicitar servicio técnico | Z Informática',
    },
    {
        path: 'mis-servicios/:numero/pago',
        data: { noindex: true },
        loadComponent: () => import('./pages/servicio-tecnico/pago/pago-servicio.component').then(m => m.PagoServicioComponent),
        canActivate: [suthGuard],
        title: 'Pagar servicio técnico | Z Informática',
    },
    {
        path: 'mis-servicios/:numero',
        title: 'Mi servicio técnico',
        data: { noindex: true },
        loadComponent: () => import('./pages/servicio-tecnico/detalle/detalle-servicio.component').then(m => m.DetalleServicioComponent),
        canActivate: [suthGuard],
    },
    {
        path: 'mis-servicios/:numero/anticipo',
        data: { noindex: true },
        loadComponent: () => import('./pages/servicio-tecnico/anticipo/anticipo-servicio.component').then(m => m.AnticipoServicioComponent),
        canActivate: [suthGuard],
        title: 'Pagar anticipo del servicio | Z Informática',
    },

    // Cualquier otra URL: página 404 (antes quedaba la pantalla en blanco).
    {
        path: '**',
        loadComponent: () => import('./pages/no-encontrado/no-encontrado.component').then((m) => m.NoEncontradoComponent),
        title: 'Página no encontrada',
        data: { noindex: true },
    },
];
