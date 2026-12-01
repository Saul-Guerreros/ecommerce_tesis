/**
 * Contratos de Cuentas a Cobrar. Reflejan, uno a uno:
 *
 *   CuentaPorCobrarResource       -> la fila de la cartera
 *   CuentaCobrarDetalleResource   -> la pantalla de gestión
 *   DeclaracionCuotaResource      -> tarjeta Comprobante
 *   CuotaMedioAdminResource       -> un medio dentro de esa tarjeta
 *   ReciboCuotaResource           -> tarjetas Recibo y Pago
 *   CtaCobrarResource             -> una fila del cronograma
 *
 * Toda bandera `puede_*` la calcula el backend. La pantalla la obedece,
 * no la recalcula: si la regla cambia, cambia en un solo lugar.
 */

// ====================================================================
//  Cartera (listado)
// ====================================================================

/** Una factura a crédito en la cartera (fila del listado). */
export interface CuentaPorCobrar {
  ven_id: number;
  /** De dónde viene la deuda: pedido a crédito o servicio técnico financiado. */
  origen?: 'PEDIDO' | 'SERVICIO';
  origen_numero?: string | null;
  ven_cliid: number;
  ven_nrodoc: string;
  ven_cli_razon: string;
  ven_cli_doc: string;
  ven_fchaem: string;
  ven_total: number;
  cuo_total: number;
  cuo_pendientes: number;
  cuo_saldo: number;
  cuo_proxvencim: string | null;
  /** Tiene al menos una cuota pendiente con vencimiento pasado. */
  vencida: boolean;
}

export interface ClienteOption {
  ven_cliid: number;
  ven_cli_razon: string;
}

export interface MetodoPagoOption {
  mpa_id: number;
  mpa_descri: string;
  mpa_codigo?: string;
}

export interface TotalesCartera {
  facturas: number;
  saldo: number;
  vencidas: number;
}

export interface CarteraPaginada {
  data: CuentaPorCobrar[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
  totales: TotalesCartera;
}

export interface FiltrosCartera {
  search?: string;
  cliente?: number | null;
  estado?: string;
  desde?: string;
  hasta?: string;
  /** PEDIDO | SERVICIO | '' (todos). */
  origen?: string;
}

// ====================================================================
//  Cronograma
// ====================================================================

/** Recibo que cubre una cuota, tal como lo ve el cronograma. */
export interface ReciboDeCuota {
  rec_id: number;
  numero: string | null;
  /** 0 anulado · 1 cobrado · 2 emitido (cobro pendiente) */
  estado: number;
  estado_label: string;
  emitido: boolean;
}

/** Una línea de producto dentro de una cuota del cronograma. */
export interface ProductoCuota {
  descripcion: string;
  cantidad: number;
  importe: number;
}

export interface CuotaCobrar {
  cco_id: number;
  numero: number;
  emision: string | null;
  vencimiento: string | null;
  importe: number;
  saldo: number;
  /** Composición como texto plano. Respaldo de la columna Productos. */
  composicion: string | null;
  /** Desglose por producto: una fila por producto dentro de la tabla. */
  productos: ProductoCuota[];
  estado: 'PENDIENTE' | 'COBRADA' | 'ANULADA';
  vencida: boolean;
  fecha_cobro: string | null;
  recibo: ReciboDeCuota | null;
  /** Elegible para entrar en un recibo nuevo. */
  puede_cobrar: boolean;
}

// ====================================================================
//  Tarjeta Comprobante
// ====================================================================

export interface ValidacionComprobante {
  observacion: string | null;
  por: string | null;
  fecha: string | null;
}

export interface ComprobanteCuota {
  ccm_id: number;
  archivo: string;
  /** Se sirve por la API: viaja con el token, no por /storage. */
  url: string;
  subido: string | null;
  /** El admin lo comparó con el banco. Habilita [Generar Recibo]. */
  validado: boolean;
  validacion: ValidacionComprobante | null;
}

export interface RecepcionCheque {
  fecha: string | null;
  por: string | null;
  observacion: string | null;
}

export interface RechazoSimple {
  motivo: string | null;
  detalle: string | null;
}

/**
 * Cheque declarado para pagar la cuota.
 *
 * `vencido` lo decide el backend y no el navegador: el reloj de la
 * máquina del administrador puede estar corrido.
 */
export interface ChequeCuota {
  cch_id: number;
  tipo: 'VISTA' | 'DIFERIDO';
  tipo_label: string;
  diferido: boolean;

  banco: string | null;
  nombre: string | null;
  nrodoc: string | null;
  nro: string | null;
  fecha_cobro: string | null;

  estado: 'EN_ESPERA' | 'DESCARTADO' | 'RECIBIDO' | 'ACREDITADO' | 'NO_ENTREGADO' | 'RECHAZADO';
  estado_label: string;

  /** ISO del plazo de 48 h, para la cuenta regresiva. */
  vence: string | null;
  vence_label: string | null;
  vencido: boolean;

  recepcion: RecepcionCheque | null;
  rechazo: RechazoSimple | null;

  puede_recibir: boolean;
  puede_rechazar: boolean;
  /** Faltan banco, titular, CI, N° o fecha de cobro del diferido. */
  falta_datos: boolean;
}

export interface RechazoMedio {
  motivo_id: number;
  motivo: string | null;
  motivo_codigo: string | null;
  detalle: string | null;
}

/** Un método de pago dentro de la declaración del cliente. */
export interface MedioDeclarado {
  cpm_id: number;
  orden: number;
  metodo: {
    mpa_id: number | null;
    codigo: string | null;
    descri: string | null;
    requcom: boolean;
  };
  monto: number;
  estado: { codigo: string | null; descripcion: string | null };
  /** Lo que declaró el cliente, sin comprobante de por medio. */
  declarado: {
    nro_transaccion: string | null;
    banco: string | null;
    fecha: string | null;
  };
  comprobante: ComprobanteCuota | null;
  /** Sólo en los medios con método CHEQUE. */
  cheque: ChequeCuota | null;
  puede_validar: boolean;
  puede_rechazar: boolean;
  rechazo: RechazoMedio | null;
  verificado: { por: string | null; fecha: string | null } | null;
}

/** El pago que el cliente declaró desde "Mis Cuotas". */
export interface DeclaracionCuota {
  cpa_id: number;
  monto: number;
  estado: { codigo: string | null; descripcion: string | null };
  declarado: string | null;
  dividido: boolean;
  cantidad: number;
  metodo: string | null;

  /** Contadores que justifican el estado de los botones. */
  comprobantes_pendientes: number;
  cheques_total: number;
  cheques_recibidos: number;
  rechazados: number;

  /** Conjunto exacto que tiene que cubrir el recibo. */
  cuotas: { cco_id: number; numero: number; importe: number }[];
  medios: MedioDeclarado[];
  evidencia_lista: boolean;
}

// ====================================================================
//  Tarjetas Recibo y Pago
// ====================================================================

/** Estados de `recibo.estado`. Hablan igual que Recibo.php. */
export const RECIBO_ANULADO = 0;
export const RECIBO_COBRADO = 1;
export const RECIBO_EMITIDO = 2;

export interface ReciboCuota {
  rec_id: number;
  numero: string | null;
  monto: number;
  estado: number;
  estado_label: string;
  cuotas: { cco_id: number; numero: number; importe: number }[];
  emision: { por: string | null; fecha: string | null };
  /** Null mientras el recibo está EMITIDO: todavía no entró la plata. */
  cobro: {
    metodo: string | null;
    nro_transaccion: string | null;
    banco: string | null;
    fecha: string | null;
    observacion: string | null;
    por: string | null;
    registrado: string | null;
  } | null;
  anulacion: { motivo: string | null; por: string | null; fecha: string | null } | null;
  puede_cobrar: boolean;
  puede_anular: boolean;
  correo: { enviado: boolean; detalle: string | null; fecha: string | null } | null;
  puede_reenviar: boolean;
}

// ====================================================================
//  Tarjetas de la columna lateral
// ====================================================================

/**
 * Datos de contacto del cliente para la gestión de mora.
 *
 * Los valores principales son los de la FACTURA (un snapshot congelado).
 * contacto_actual sólo viene cuando la ficha del cliente tiene otro
 * teléfono o correo: el del documento no se puede pisar, pero para cobrar
 * importa el número que atiende hoy.
 */
export interface ClienteCuenta {
  cli_id: number | null;
  nombre: string | null;
  tipo_doc: string;
  documento: string | null;
  telefono: string | null;
  correo: string | null;
  direccion: string | null;
  tipo: string;
  contacto_actual: { telefono: string | null; correo: string | null } | null;
}

export interface TimbradoFactura {
  numero: string | null;
  inicio: string | null;
  vencimiento: string | null;
  /** Vigencia al día de hoy. No invalida esta factura. */
  vigente: boolean;
}

export interface TotalesFactura {
  exentas: number;
  grav5: number;
  grav10: number;
  subtotal: number;
  iva5: number;
  iva10: number;
  total_iva: number;
  total: number;
}

/** Estado de la declaración electrónica (SIFEN). */
export interface FacturaElectronica {
  /** 1 Pendiente · 2 Aprobada · 3 Rechazada */
  estado: number;
  estado_label: string;
  cdc: string | null;
  mensaje: string | null;
  error: string | null;
  aprobado: string | null;
  correo_enviado: boolean | null;
  correo_detalle: string | null;
}

export interface FacturaCredito {
  ven_id: number;
  numero: string | null;
  fecha: string | null;
  condicion: string;
  cuotas: number;
  /** 1 Emitida · 2 Cobrada · 9 Anulada */
  estado: number;
  estado_label: string;
  timbrado: TimbradoFactura;
  totales: TotalesFactura;
  fe: FacturaElectronica | null;
  /** Habilita [Ver Factura]: el KuDE existe en disco. */
  pdf_disponible: boolean;
}

/** De dónde salió la deuda. Son enlaces, no copias de datos. */
export interface OrigenDeuda {
  pedido: { ped_id: number; numero: string | null; creado: string | null } | null;
  solicitud: {
    scr_id: number;
    numero: string | null;
    plazo: number;
    cuota_mensual: number | null;
  } | null;
}

/**
 * Un evento de auditoría. `por` en null significa que lo hizo el cliente
 * desde la tienda, no que falte el dato.
 */
export interface EventoHistorial {
  iso: string;
  fecha: string;
  tipo: 'FACTURA' | 'DECLARACION' | 'VALIDACION' | 'CHEQUE_RECIBIDO'
      | 'RECHAZO' | 'RECIBO_EMITIDO' | 'COBRO' | 'ANULACION';
  titulo: string;
  detalle: string | null;
  por: string | null;
}

// ====================================================================
//  Detalle completo
// ====================================================================

export interface ResumenCuenta {
  cliente: { cli_id: number; nombre: string | null; doc: string | null };
  factura: { numero: string | null; fecha: string | null; estado: number };
  estado_general: {
    codigo: 'ANULADA' | 'CANCELADA' | 'VENCIDA' | 'AL_DIA';
    descripcion: string;
  };
  total_financiado: number;
  saldo_pendiente: number;
  cuotas_pagadas: number;
  cuotas_total: number;
  cuotas_vencidas: number;
  /** Deuda en TODAS las facturas del cliente, no sólo en ésta. */
  deuda_cliente: number;
}

export interface CuentaCobrarDetalle {
  ven_id: number;
  resumen: ResumenCuenta;

  // ---------- Columna lateral ----------
  cliente: ClienteCuenta;
  factura: FacturaCredito;
  origen: OrigenDeuda;
  /** Más reciente primero. */
  historial: EventoHistorial[];

  // ---------- Columna principal ----------
  cuotas: CuotaCobrar[];
  declaracion: DeclaracionCuota | null;
  recibo: ReciboCuota | null;


  operacion: {
    /** Cuotas que entran en el recibo a emitir. */
    cuotas_sugeridas: number[];
    puede_generar_recibo: boolean;
    /** Por qué [Generar Recibo] está deshabilitado. */
    motivo_recibo: string | null;
  };
    /** Qué cuota están mostrando las tarjetas Comprobante, Recibo y Pago. */
  consulta?: ConsultaCuota;
}

/** Respuesta común de todas las acciones de la pantalla. */
export interface RespuestaGestion {
  message: string;
  data: CuentaCobrarDetalle;
   envio?: { enviado: boolean; detalle: string };
}

// ====================================================================
//  Catálogos
// ====================================================================

export interface MotivoRechazo {
  mrp_id: number;
  mrp_codigo: string;
  mrp_descri: string;
  mrp_requdet: boolean;
}

/**
 * Los motivos vienen separados por ámbito desde la API: el modal del
 * comprobante no debe ofrecer «El titular del cheque no coincide» ni el
 * del cheque «El comprobante es ilegible».
 */
export interface GestionConfig {
  motivos_rechazo: MotivoRechazo[];
  motivos_rechazo_cheque: MotivoRechazo[];
  cheque: {
    tipos: Record<string, string>;
    estados: Record<string, string>;
    horas_plazo: number;
  };
  metodos: MetodoPagoOption[];
}

// ====================================================================
//  Payloads
// ====================================================================

export interface ValidarComprobanteCuotaPayload {
  confirma_monto: boolean;
  observacion?: string | null;
}

export interface RechazarPagoCuotaPayload {
  motivo_id: number;
  detalle?: string | null;
}

export interface RecibirChequeCuotaPayload {
  confirma: boolean;
  observacion?: string | null;
}

export interface RechazarChequeCuotaPayload {
  motivo_id: number;
  detalle?: string | null;
  confirma: boolean;
}

export interface GenerarReciboPayload {
  cuotas: number[];
}

/**
 * No lleva monto: sin pagos parciales el importe es el total del recibo.
 * Lo que el admin confirma es que ese total ingresó.
 */
export interface RegistrarCobroCuotaPayload {
  rec_mpaid: number;
  rec_fecha: string;
  rec_nrotrx?: string | null;
  rec_banco?: string | null;
  rec_observ?: string | null;
  confirma_monto: boolean;
}

/** Qué cuota están mostrando las tarjetas Comprobante, Recibo y Pago. */
export interface ConsultaCuota {
  cuota_id: number | null;
  numero: number | null;
  en_curso: boolean;
}