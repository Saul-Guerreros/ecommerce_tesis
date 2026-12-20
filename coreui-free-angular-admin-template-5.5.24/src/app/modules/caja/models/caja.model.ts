/** Gestión básica de caja (RF-035). Espeja CajaController del backend. */

export interface CajaItem {
  caj_id: number;
  descripcion: string;
  punto: string;
  tipo: 'FISICA' | 'VIRTUAL';
  sucursal: string | null;
}

export interface MedioResumen {
  mpa_id: number | null;
  metodo: string;
  efectivo: boolean;
  cantidad: number;
  total: number;
}

export interface ResumenCaja {
  fondo_inicial: number;
  efectivo_cobrado: number;
  efectivo_esperado: number;
  otros_medios: number;
  total_cobrado: number;
  cantidad_cobros: number;
  anulados: { cantidad: number; total: number };
  /** true en un turno cerrado: los montos son los del momento del cierre. */
  al_cierre?: boolean;
  /** Cobros anulados después del cierre (no modifican el cierre). */
  anulados_post_cierre?: { cantidad: number; total: number };
  medios: MedioResumen[];
}

export interface CierreCaja {
  fecha: string | null;
  usuario: string | null;
  automatico: boolean;
  esperado: number;
  declarado: number;
  diferencia: number;
  observacion: string | null;
}

export interface AperturaCaja {
  ape_id: number;
  caja: CajaItem | null;
  usuario: string | null;
  ape_usuid: number | null;
  automatica: boolean;
  fecha: string | null;
  abierta_en: string | null;
  fondo_inicial: number;
  estado: 'ABIERTA' | 'CERRADA';
  observacion: string | null;
  de_dia_anterior: boolean;
  cierre: CierreCaja | null;
  resumen?: ResumenCaja;
  total_cobrado?: number;
}

export interface ReciboTurno {
  rec_id: number;
  numero: string | null;
  factura: string | null;
  origen: string;
  referencia: string | null;
  metodo: string | null;
  efectivo: boolean;
  monto: number;
  cobrado_en: string | null;
  cobrado_por: string | null;
  estado: number;
  anulado_en: string | null;
  motivo_anulacion: string | null;
  anulado_post_cierre: boolean;
}

export interface ArqueoTurno {
  arq_id: number;
  tipo: 'PARCIAL' | 'CIERRE';
  fecha: string | null;
  usuario: string;
  esperado: number;
  contado: number;
  diferencia: number;
  observacion: string | null;
  denominaciones: { valor: number; cantidad: number; subtotal: number }[];
  medios: { metodo: string; registrado: number; declarado: number; diferencia: number }[];
}

export interface DetalleTurno extends AperturaCaja {
  resumen: ResumenCaja;
  recibos: ReciboTurno[];
  arqueos: ArqueoTurno[];
}

export interface Denominacion {
  den_id: number;
  valor: number;
  tipo: number; // 1 billete, 2 moneda
}

export interface EstadoCaja {
  apertura: AperturaCaja | null;
  cajas_disponibles: CajaItem[];
  cajas: CajaItem[];
  denominaciones: Denominacion[];
}

export interface ArqueoPayload {
  monto_contado?: number | null;
  denominaciones?: { den_id: number; cantidad: number }[];
  medios?: { mpa_id: number; monto: number }[];
  observacion?: string | null;
}

export interface FiltrosHistorial {
  desde?: string;
  hasta?: string;
  estado?: string;
  caja_id?: string;
  page?: number;
}

export interface PaginaHistorial {
  data: AperturaCaja[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}
