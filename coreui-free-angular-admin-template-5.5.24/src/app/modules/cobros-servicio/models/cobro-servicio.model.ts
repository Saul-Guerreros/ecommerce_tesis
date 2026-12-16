import { FacturaAnulada, FacturaServicio } from './factura-servicio.model';

/** Pago del servicio, vista del panel (ServicioPagoResource). */
export interface PagoServicio {
  spa_id: number;
  orden: number;
  tipo: 'ANTICIPO' | 'SALDO' | 'TOTAL';
  canal: 'WEB' | 'MOSTRADOR';
  creado: string | null;
  metodo: { mpa_id: number | null; codigo: string | null; descri: string | null; requcom: boolean };
  monto_asignado: number;
  estado: { codigo: string | null; descripcion: string | null };
  /** Ya está declarado en una factura emitida (no se rechaza: corresponde NC). */
  facturado: boolean;

  comprobante: {
    sco_id: number;
    archivo: string;
    url: string;
    subido: string | null;
    validado: boolean;
    validacion: { observacion: string | null; por: string | null; fecha: string } | null;
  } | null;

  /** Cobro registrado contra la factura (cobro_venta). */
  cobro: {
    cob_id: number;
    monto: number;
    metodo: string | null;
    nro_transaccion: string | null;
    banco: string | null;
    fecha: string | null;
    observacion: string | null;
    por: string | null;
    registrado: string | null;
    puede_anular: boolean;
  } | null;

  /** Quién lo registró en el mostrador y dónde. */
  cajero: { por: string | null; sucursal: string | null } | null;

  puede_validar: boolean;
  puede_rechazar: boolean;
  puede_cobrar: boolean;
   /** Tarjeta "Recepción de cheque" (misma forma que el cheque del pedido). */
  cheque: ChequeServicio | null;

  /** Ciclo anterior (sin cobro_venta). */
  verificacion: {
    monto_verificado: number | null; nro_transaccion: string | null; banco: string | null;
    fecha_pago: string | null; por: string | null; fecha: string | null;
  } | null;

  rechazo: { motivo_id: number; motivo: string | null; motivo_codigo: string | null; detalle: string | null; faltante: number | null } | null;
  observacion: string | null;
}

export type EstadoCheque = 'EN_ESPERA' | 'DESCARTADO' | 'RECIBIDO' | 'ACREDITADO' | 'NO_ENTREGADO' | 'RECHAZADO';

/** EstadoPagoServicioService::resumen() */
export interface ResumenPagoServicio {
  total: number;
  consolidado: boolean;
  anticipo: number;
  confirmado: number;
  en_verificacion: number;
  cheque_pendiente: number;
  comprometido: number;
  saldo: number;
  admite_pagos: boolean;
  /** Crédito en curso o factura a crédito (el saldo no lleva medios de pago). */
  financiado?: boolean;
}

export interface ChequeServicio {
  sch_id: number;
  tipo: 'VISTA' | 'DIFERIDO';
  tipo_label: string;
  diferido: boolean;
  banco: string | null;
  nombre: string | null;
  nrodoc: string | null;
  nro: string | null;
  fecha_cobro: string | null;
  fecha_cobro_iso: string | null;
  estado: EstadoCheque;
  estado_label: string;
  vence: string | null;
  vence_label: string | null;
  vencido: boolean;
  recepcion: { fecha: string; por: string | null; observacion: string | null } | null;
  rechazo: { motivo: string | null; detalle: string | null } | null;
  puede_editar: boolean;
  puede_descartar: boolean;
  puede_recibir: boolean;
  puede_rechazar: boolean;
  falta_datos: boolean;
}

/** Datos del cheque que se cargan (mostrador o edición). */
export interface ChequeDatos {
  tipo: 'VISTA' | 'DIFERIDO';
  banco: string;
  nombre: string;
  nrodoc: string;
  nro: string;
  fecha_cobro: string | null;
}


/** Lo decide el backend (permiso + sucursal + estado). */
export interface AccionesCobro {
  declarar_anticipo: boolean;
  tope_anticipo: number | null;
  generar_anticipo: boolean;
  generar_factura: boolean;
  /** Crédito de servicio aceptado: la factura se emite desde la sección Crédito. */
  generar_factura_credito?: boolean;
  saldo_por_declarar: number;
  declarar_medios: boolean;
  /** Final ya emitida con saldo reabierto (p. ej. cheque rebotado): se declaran medios nuevos. */
  declarar_saldo?: boolean;
  cobrar_entregar: boolean;
   /** Según los flags de Datos de Pago para la modalidad de la solicitud. */
  cheque_habilitado: boolean;
  cheque_motivo: string | null;
  verificar: boolean;
  cobrar: boolean;
}

export interface DevolucionItem {
  dev_id: number;
  monto: number;
  metodo: string | null;
  nro_transaccion: string | null;
  banco: string | null;
  fecha: string | null;
  observacion: string | null;
  por: string | null;
  anulada: boolean;
  motivo_anulacion: string | null;
  puede_anular: boolean;
}

export interface DevolucionNota {
  ncv_id: number;
  factura: 'ANTICIPO' | 'FINAL';
  numero: string;
  fecha: string | null;
  total: number;
  anulada: boolean;
  fe: { estado: 'PENDIENTE' | 'APROBADA' | 'RECHAZADA'; cdc: string | null } | null;
  devuelto: number;
  por_devolver: number;
  puede_devolver: boolean;
  devoluciones: DevolucionItem[];
}

/** Bloque "Devoluciones" (CobroServicioConsultaService::devolucion). */
export interface DevolucionServicio {
  disponible: number;
  por_devolver: number;
  puede_acreditar: boolean;
  liberacion: { aplicado: number; liberado: number; fecha: string | null; automatica: boolean } | null;
  puede_liberar: boolean;
  notas: DevolucionNota[];
}

/** GET /admin/servicios/cobros/{id}: sección "Pagos" del detalle y de A5. */
export interface CobroDetalle {
  sse_id: number;
  sse_numero: string;
  estado_pago: { codigo: string; descripcion: string } | null;
  resumen: ResumenPagoServicio;
  pagos: PagoServicio[];
  facturas: { anticipo: FacturaServicio | null; final: FacturaServicio | null };
  acciones: AccionesCobro;
  devolucion: DevolucionServicio | null;
  anuladas: FacturaAnulada[];
}

/** Medio que el cajero declara antes de emitir una factura. */
export interface MedioDeclarado { mpa_codigo: string; monto: number; cheque?: ChequeDatos | null }

export interface MetodoPagoOpcion { mpa_id: number; mpa_codigo: string; mpa_descri: string; mpa_requcom: boolean }
export interface MotivoRechazo { mrp_id: number; mrp_codigo: string; mrp_descri: string; mrp_requdet: boolean }

export interface CobroConfig {
  estados: { epa_id: number; epa_codigo: string; epa_descri: string }[];
  metodos: MetodoPagoOpcion[];
  motivos: MotivoRechazo[];
   motivos_rechazo_cheque: MotivoRechazo[];
  cheque: {
    habilitado: boolean;
    tipos: { codigo: 'VISTA' | 'DIFERIDO'; descri: string }[];
    estados: Record<string, string>;
    horas_plazo: number;
    /** ctn_cheque_stock = RECEPCION: el equipo puede salir con el cheque recibido. */
    entrega_al_recibir: boolean;
  };
  sucursales: { suc_id: number; suc_nombre: string }[];
  permisos: { cobrar: boolean; verificar: boolean; nota_credito: boolean };
}

/** Fila de la bandeja (CobroServicioListaResource). */
export interface CobroFila {
  spa_id: number;
  orden: number;
  tipo: string;
  canal: 'WEB' | 'MOSTRADOR';
  creado: string | null;
  metodo: string | null;
  metodo_codigo: string | null;
  monto: number;
  estado: { codigo: string | null; descripcion: string | null };
  tiene_comprobante: boolean;
  solicitud: {
    sse_id: number; sse_numero: string; estado: string | null; total: number;
    sucursal: string | null; cliente: string | null; cedula: string | null;
  };
}

export interface CobroFiltros {
  buscar: string;
  estado: string;
  canal: string;
  mpa_id: string | number;
  suc_id: string | number;
  desde: string;
  hasta: string;
}

export interface CobrosPaginado {
  data: CobroFila[];
  meta: { current_page: number; last_page: number; per_page: number; total: number; desde: number; hasta: number };
}

/** Respuesta de toda acción sobre pagos: la sección se refresca con 'data'. */
export interface RespuestaCobro {
  message: string;
  data: CobroDetalle;
}

/** Medios que se pueden declarar en el mostrador (MediosPagoServicioRequest). */
export const MEDIOS_MOSTRADOR = ['CONTRAENTREGA', 'TRANSFERENCIA', 'BILLETERA_MOVIL', 'CHEQUE'];