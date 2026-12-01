import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';

import {
  CarteraPaginada, ClienteOption, CuentaCobrarDetalle, FiltrosCartera, GenerarReciboPayload,
  GestionConfig, MetodoPagoOption, RechazarChequeCuotaPayload,
  RechazarPagoCuotaPayload, RecibirChequeCuotaPayload,
  RegistrarCobroCuotaPayload, RespuestaGestion,
  ValidarComprobanteCuotaPayload,
} from '../models/cuenta-por-cobrar.model';
import { environment } from '../../../../environments/environment';

/**
 * Sin headers manuales: el token JWT lo agrega auth.interceptor.ts,
 * registrado globalmente en app.config.ts.
 *
 * Todas las acciones de gestión devuelven el MISMO payload
 * (RespuestaGestion), así la pantalla se refresca con la respuesta en
 * lugar de volver a pedir el detalle. Evita un segundo request y, sobre
 * todo, evita que la pantalla quede un instante mostrando datos viejos.
 */
@Injectable({ providedIn: 'root' })
export class CuentasPorCobrarService {
  private apiUrl = `${environment.apiUrl}/admin/cuentas-por-cobrar`;

  constructor(private http: HttpClient) {}

  // ---------- Cartera ----------

  /** Cartera paginada: data de la página + meta + totales de TODO lo filtrado. */
  getAll(filtros: FiltrosCartera = {}, page = 1, perPage = 25): Observable<CarteraPaginada> {
    let params = new HttpParams()
      .set('page', String(page))
      .set('per_page', String(perPage));

    if (filtros.search) params = params.set('search', filtros.search);
    if (filtros.cliente) params = params.set('cliente', String(filtros.cliente));
    if (filtros.estado) params = params.set('estado', filtros.estado);
    if (filtros.desde) params = params.set('desde', filtros.desde);
    if (filtros.hasta) params = params.set('hasta', filtros.hasta);
    if (filtros.origen) params = params.set('origen', filtros.origen);

    return this.http.get<CarteraPaginada>(this.apiUrl, { params });
  }

  /** Combos de los filtros de la cartera. */
  getConfig(): Observable<{ clientes: ClienteOption[]; metodos: MetodoPagoOption[] }> {
    return this.http.get<{ clientes: ClienteOption[]; metodos: MetodoPagoOption[] }>(
      `${this.apiUrl}/config`,
    );
  }

  // ---------- Gestión de la cuenta ----------

  /** Catálogos de los modales: motivos por ámbito y métodos de pago. */
  getConfigGestion(): Observable<GestionConfig> {
    return this.http.get<GestionConfig>(`${this.apiUrl}/gestion/config`);
  }

  /** Con cuotaId las tarjetas muestran esa cuota; sin él, la operación en curso. */
  getDetalle(venId: number, cuotaId?: number | null): Observable<{ data: CuentaCobrarDetalle }> {
    let params = new HttpParams();
    if (cuotaId) params = params.set('cuota', String(cuotaId));

    return this.http.get<{ data: CuentaCobrarDetalle }>(`${this.apiUrl}/${venId}`, { params });
  }

    /**
   * KuDE de la factura a crédito, para [Ver Factura]. Como blob: la ruta
   * exige token JWT, así que un <a href> directo daría 401.
   */
  facturaPdf(venId: number): Observable<Blob> {
    return this.http.get(`${this.apiUrl}/${venId}/factura`, { responseType: 'blob' });
  }

  // ---------- 1. Tarjeta Comprobante ----------

  /** Paso 1: el admin da por bueno el comprobante. No mueve plata. */
  validarComprobante(
    cpmId: number,
    payload: ValidarComprobanteCuotaPayload,
  ): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(
      `${this.apiUrl}/medios/${cpmId}/comprobante/validar`,
      payload,
    );
  }

  rechazarPago(
    cpmId: number,
    payload: RechazarPagoCuotaPayload,
  ): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(
      `${this.apiUrl}/medios/${cpmId}/rechazar`,
      payload,
    );
  }

  /** El papel llegó a la sucursal. Acá no hay stock de por medio. */
  recibirCheque(
    cpmId: number,
    payload: RecibirChequeCuotaPayload,
  ): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(
      `${this.apiUrl}/medios/${cpmId}/cheque/recibir`,
      payload,
    );
  }

  rechazarCheque(
    cpmId: number,
    payload: RechazarChequeCuotaPayload,
  ): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(
      `${this.apiUrl}/medios/${cpmId}/cheque/rechazar`,
      payload,
    );
  }

  /** El comprobante se trae como blob porque la ruta exige token JWT. */
  comprobante(cpmId: number): Observable<Blob> {
    return this.http.get(`${this.apiUrl}/medios/${cpmId}/comprobante`, {
      responseType: 'blob',
    });
  }

  // ---------- 2. Tarjeta Recibo ----------

  /**
   * Paso 2: emite el recibo numerado. Las cuotas viajan en el cuerpo
   * porque un recibo puede cubrir varias.
   */
  generarRecibo(payload: GenerarReciboPayload): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(`${this.apiUrl}/recibos/generar`, payload);
  }

  // ---------- 3. Tarjeta Pago ----------

  /** Paso 3: entra la plata. Las cuotas quedan COBRADAS. */
  registrarCobro(
    recId: number,
    payload: RegistrarCobroCuotaPayload,
  ): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(
      `${this.apiUrl}/recibos/${recId}/cobrar`,
      payload,
    );
  }

    /** PDF del recibo, como blob: la ruta exige token JWT. */
  reciboPdf(recId: number): Observable<Blob> {
    return this.http.get(`${this.apiUrl}/recibos/${recId}/pdf`, { responseType: 'blob' });
  }

  reenviarRecibo(
    recId: number,
    canal: 'CORREO' | 'WHATSAPP',
    destino: string | null,
  ): Observable<RespuestaGestion> {
    return this.http.post<RespuestaGestion>(
      `${this.apiUrl}/recibos/${recId}/reenviar`,
      { canal, destino },
    );
  }

  /**
   * Anula el recibo entero. Si ya estaba cobrado, todas sus cuotas
   * vuelven a Pendiente.
   */
  anularRecibo(recId: number, motivo: string): Observable<RespuestaGestion> {
    return this.http.patch<RespuestaGestion>(
      `${this.apiUrl}/recibos/${recId}/anular`,
      { rec_motanu: motivo },
    );
  }
}