import { HttpClient, HttpParams } from '@angular/common/http';
import { Inject, Injectable, PLATFORM_ID, signal } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';
import { Observable, tap } from 'rxjs';
import { URL_SERVICIOS } from '../../config/config';
import {
  AceptarOfertaRequest,
  ConfigConfirmacionResponse,
  ConfigCreditoResponse,
  GuardarLaboralRequest,
  GuardarPersonalRequest,
  GuardarReferenciaRequest,
  RespuestaOfertaResponse,
  SolicitudCreditoGenerada,
  SolicitudGeneradaResponse,
  SolicitudLaboral,
  SolicitudPersonal,
  SolicitudReferencia,
  DisponibilidadCreditoResponse,
  CheckoutCreditoContexto,
  ConfirmarCheckoutCreditoRequest,
  PedidoCreditoCreado,
  CreditoServicioEstado,
  OrigenCreditoServicio,
} from '../models/credito.model';

/** sessionStorage: el wizard sobrevive a una recarga sin perder el servicio elegido. */
const CLAVE_ORIGEN = 'credito_origen_servicio';

/**
 * Servicio HTTP del wizard de Solicitud de Crédito. Mismo patrón que
 * CheckoutService: signals para el estado del borrador en curso +
 * métodos que pegan contra /tienda/credito/*.
 *
 * También concentra la respuesta del cliente a la oferta aprobada y el
 * contador de ofertas pendientes que muestra el menú de cuenta.
 */
@Injectable({ providedIn: 'root' })
export class CreditoService {
  private readonly URL = `${URL_SERVICIOS}/tienda/credito`;

  readonly personal = signal<SolicitudPersonal | null>(null);
  readonly laboral = signal<SolicitudLaboral | null>(null);
  readonly referencias = signal<SolicitudReferencia[] | null>(null);

  /** Ofertas aprobadas esperando respuesta del cliente (número rojo del menú). */
  readonly ofertasPendientes = signal(0);

  /**
   * Crédito de servicio técnico: servicio y plan elegidos en "Mis servicios".
   * Mientras esté cargado, el wizard financia ese servicio y no el carrito.
   */
  readonly origenServicio = signal<OrigenCreditoServicio | null>(null);

  private readonly esNavegador: boolean;

  constructor(private http: HttpClient, @Inject(PLATFORM_ID) platformId: Object) {
    this.esNavegador = isPlatformBrowser(platformId);
    this.origenServicio.set(this.leerOrigen());
  }

  // ---------- Crédito de servicio técnico ----------

  /** Planes disponibles y solicitud en curso del servicio. */
  creditoServicio(numero: string): Observable<{ data: CreditoServicioEstado }> {
    return this.http.get<{ data: CreditoServicioEstado }>(`${URL_SERVICIOS}/tienda/servicios/${numero}/credito`);
  }

  /** El wizard pasa a financiar este servicio con este plan. */
  iniciarCreditoServicio(numero: string, cuotas: number): void {
    const origen = { numero, cuotas };
    this.origenServicio.set(origen);
    this.escribirOrigen(origen);
  }

  /** Vuelve el wizard al crédito del carrito. */
  limpiarOrigenServicio(): void {
    this.origenServicio.set(null);
    this.escribirOrigen(null);
  }

  /** ?servicio=&cuotas= para config y confirmación cuando hay un servicio cargado. */
  private paramsOrigen(): HttpParams {
    const o = this.origenServicio();
    return o ? new HttpParams().set('servicio', o.numero).set('cuotas', String(o.cuotas)) : new HttpParams();
  }

  private leerOrigen(): OrigenCreditoServicio | null {
    if (!this.esNavegador) return null;
    try {
      const crudo = sessionStorage.getItem(CLAVE_ORIGEN);
      return crudo ? (JSON.parse(crudo) as OrigenCreditoServicio) : null;
    } catch {
      return null;
    }
  }

  private escribirOrigen(origen: OrigenCreditoServicio | null): void {
    if (!this.esNavegador) return;
    try {
      origen ? sessionStorage.setItem(CLAVE_ORIGEN, JSON.stringify(origen)) : sessionStorage.removeItem(CLAVE_ORIGEN);
    } catch {
      /* almacenamiento bloqueado: alcanza con el estado en memoria */
    }
  }

  // ---------- Configuración inicial (catálogos + borrador existente) ----------

  config(): Observable<ConfigCreditoResponse> {
    return this.http.get<ConfigCreditoResponse>(`${this.URL}/config`, { params: this.paramsOrigen() }).pipe(
      tap((resp) => {
        this.personal.set(resp.personal);
        this.laboral.set(resp.laboral);
        this.referencias.set(resp.referencias);
      })
    );
  }

  // ---------- Disponibilidad (antes de abrir el wizard) ----------

  disponibilidad(): Observable<DisponibilidadCreditoResponse> {
    return this.http.get<DisponibilidadCreditoResponse>(`${this.URL}/disponibilidad`);
  }

  // ---------- Paso 1: Datos personales ----------

  guardarPersonal(datos: GuardarPersonalRequest) {
    return this.http
      .post<{ message: string; data: SolicitudPersonal }>(`${this.URL}/personal`, datos)
      .pipe(tap((resp) => this.personal.set(resp.data)));
  }

  // ---------- Paso 2: Datos laborales ----------

  guardarLaboral(datos: GuardarLaboralRequest) {
    return this.http
      .post<{ message: string; data: SolicitudLaboral }>(`${this.URL}/laboral`, datos)
      .pipe(tap((resp) => this.laboral.set(resp.data)));
  }

  // ---------- Paso 3: Referencias ----------

  guardarReferencias(referencias: GuardarReferenciaRequest[]) {
    return this.http
      .post<{ message: string; data: SolicitudReferencia[] }>(`${this.URL}/referencias`, { referencias })
      .pipe(tap((resp) => this.referencias.set(resp.data)));
  }

  // ---------- Paso 4: Confirmación ----------

  configConfirmacion(): Observable<ConfigConfirmacionResponse> {
    return this.http.get<ConfigConfirmacionResponse>(`${this.URL}/confirmacion`, { params: this.paramsOrigen() });
  }

  generar(): Observable<SolicitudGeneradaResponse> {
    const o = this.origenServicio();
    const cuerpo = o ? { scr_declar: true, servicio: o.numero, cuotas: o.cuotas } : { scr_declar: true };
    return this.http.post<SolicitudGeneradaResponse>(`${this.URL}/generar`, cuerpo);
  }

  // ---------- "Mis solicitudes" ----------

  listar(): Observable<{ data: SolicitudCreditoGenerada[] }> {
    return this.http.get<{ data: SolicitudCreditoGenerada[] }>(`${this.URL}/solicitudes`);
  }

  detalle(id: number): Observable<{ data: SolicitudCreditoGenerada }> {
    return this.http.get<{ data: SolicitudCreditoGenerada }>(`${this.URL}/solicitudes/${id}`);
  }

  // ---------- Respuesta a la oferta aprobada ----------

  aceptar(id: number, datos: AceptarOfertaRequest): Observable<RespuestaOfertaResponse> {
    return this.http
      .post<RespuestaOfertaResponse>(`${this.URL}/solicitudes/${id}/aceptar`, datos)
      .pipe(tap(() => this.cargarPendientes()));
  }

  rechazar(id: number): Observable<RespuestaOfertaResponse> {
    return this.http
      .post<RespuestaOfertaResponse>(`${this.URL}/solicitudes/${id}/rechazar`, {})
      .pipe(tap(() => this.cargarPendientes()));
  }

  // ---------- Checkout de la solicitud aceptada ----------

  checkoutContexto(id: number): Observable<{ data: CheckoutCreditoContexto }> {
    return this.http.get<{ data: CheckoutCreditoContexto }>(`${this.URL}/solicitudes/${id}/checkout`);
  }

  confirmarCheckout(
    id: number,
    datos: ConfirmarCheckoutCreditoRequest,
  ): Observable<{ message: string; data: PedidoCreditoCreado }> {
    return this.http
      .post<{ message: string; data: PedidoCreditoCreado }>(`${this.URL}/solicitudes/${id}/checkout/confirmar`, datos)
      .pipe(tap(() => this.cargarPendientes()));
  }

  // ---------- Contador de ofertas pendientes (menú de cuenta) ----------

  cargarPendientes(): void {
    this.http
      .get<{ data: { cantidad: number } }>(`${this.URL}/solicitudes/pendientes`)
      .subscribe({
        next: (resp) => this.ofertasPendientes.set(resp.data.cantidad),
        // Es un aviso secundario: si falla, no se interrumpe la navegación.
        error: () => {},
      });
  }

  limpiarPendientes(): void {
    this.ofertasPendientes.set(0);
  }

  /** Limpia el estado en memoria. Se llama tras generar() o al abandonar el wizard. */
  reiniciar(): void {
    this.personal.set(null);
    this.laboral.set(null);
    this.referencias.set(null);
  }
}