/** Plan de cuotas del crédito de servicio técnico (plan_cuota_servicio). */
export interface PlanCuotaServicio {
  pcs_id: number;
  pcs_cantidad: number;
  pcs_recargo_pct: number;
  pcs_monto_min: number;
  pcs_estado: boolean;
}

/** Un plan ofrecido para el saldo de un servicio concreto. */
export interface PlanOfrecido {
  cantidad: number;
  recargo_pct: number;
  monto_cuota: number;
  total: number;
  recargo: number;
}

export interface SolicitudCreditoServicioResumen {
  scr_id: number;
  numero: string;
  estado: 'PENDIENTE' | 'EN_REVISION' | 'APROBADA' | 'ACEPTADA' | string;
  estado_desc: string;
  canal: 'WEB' | 'MOSTRADOR';
  total: number;
  plazo: number;
  cuota: number;
  vigencia: string | null;
  oferta_vigente: boolean;
  plazo_vigente: boolean;
}

/** Última solicitud cerrada sin crédito (rechazada por el admin, oferta rechazada o vencida). */
export interface SolicitudCreditoCerrada extends SolicitudCreditoServicioResumen {
  motivo: string | null;
  fecha: string | null;
}

/** GET admin/servicios/cobros/{id}/credito */
export interface CreditoServicioEstado {
  permitido: boolean;
  motivo: string | null;
  total: number;
  anticipo: number;
  monto: number;
  planes: PlanOfrecido[];
  solicitud: SolicitudCreditoServicioResumen | null;
  ultima_cerrada: SolicitudCreditoCerrada | null;
  factura_a_credito: boolean;
  perfil: { scr_cedula: string | null; scr_nombre: string; scr_apelli: string; scr_fechna: string | null };
}

/** Catálogos del formulario de mostrador. */
export interface CatalogosSolicitudCredito {
  tipos_profesion: { tpr_id: number; tpr_descri: string }[];
  profesiones: { pro_id: number; pro_descri: string }[];
  ciudades: { ciu_id: number; ciu_descri: string }[];
  estados_civiles: string[];
  tipos_vivienda: string[];
  relaciones: string[];
  minimo_referencias: number;
}

export interface ReferenciaMostrador {
  scf_nombre: string;
  scf_celula: string;
  scf_relaci: string;
}

/** Cuerpo de POST admin/servicios/cobros/{id}/credito (mismos campos que el wizard de la tienda). */
export interface SolicitudMostradorPayload {
  scr_cedula: string; scr_nombre: string; scr_apelli: string; scr_fechna: string;
  scr_celula: string; scr_email: string | null;
  scr_ciuid: number | null; scr_barrio: string; scr_calle: string; scr_nrocasa: string | null; scr_referen: string | null;
  scr_estciv: string; scr_tprid: number | null; scr_proid: number | null; scr_tipviv: string;
  scr_sertit: string | null; scr_relsti: string | null;
  scr_empres: string; scr_dirlab: string; scr_tellab: string; scr_cargo: string; scr_ingres: number | null; scr_fecing: string;
  referencias: ReferenciaMostrador[];
  cuotas: number | null;
}

/** GET admin/servicios/cobros/creditos: créditos de servicio en curso (bandeja). */
export interface CreditoServicioEnCurso {
  scr_id: number;
  numero: string;
  estado: string;
  estado_desc: string;
  canal: 'WEB' | 'MOSTRADOR';
  total: number;
  plazo: number;
  vigencia: string | null;
  servicio: {
    sse_id: number; sse_numero: string; estado: string | null;
    sucursal: string | null; cliente: string; cedula: string | null;
  };
}
