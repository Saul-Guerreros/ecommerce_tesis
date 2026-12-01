import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { map } from 'rxjs/operators';
import { environment } from '../../../../environments/environment';
import {
  CatalogosSolicitudCredito, CreditoServicioEnCurso, CreditoServicioEstado, PlanCuotaServicio, SolicitudMostradorPayload,
} from '../models/credito-servicio.model';

/**
 * Crédito de servicio técnico en el panel: planes de cuotas, estado del
 * crédito de un servicio, carga en el local y respuesta del cliente.
 * La evaluación es la misma de "Gestión de créditos" (SolicitudesCreditoService).
 */
@Injectable({ providedIn: 'root' })
export class CreditoServicioService {
  private readonly api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  // ---------- Planes ----------

  planes(): Observable<PlanCuotaServicio[]> {
    return this.http.get<{ data: PlanCuotaServicio[] }>(`${this.api}/admin/credito/planes-servicio`).pipe(map((r) => r.data));
  }

  crearPlan(plan: Omit<PlanCuotaServicio, 'pcs_id'>): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/admin/credito/planes-servicio`, plan);
  }

  actualizarPlan(id: number, plan: Omit<PlanCuotaServicio, 'pcs_id'>): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(`${this.api}/admin/credito/planes-servicio/${id}`, plan);
  }

  // ---------- Crédito de un servicio ----------

  /** Créditos de servicio en curso: la bandeja de cobros no los muestra (no tienen pagos). */
  enCurso(): Observable<CreditoServicioEnCurso[]> {
    return this.http.get<{ data: CreditoServicioEnCurso[] }>(`${this.api}/admin/servicios/cobros/creditos`)
      .pipe(map((r) => r.data));
  }

  estado(servicioId: number): Observable<CreditoServicioEstado> {
    return this.http.get<{ data: CreditoServicioEstado }>(`${this.api}/admin/servicios/cobros/${servicioId}/credito`)
      .pipe(map((r) => r.data));
  }

  catalogos(): Observable<CatalogosSolicitudCredito> {
    return this.http.get<CatalogosSolicitudCredito>(`${this.api}/admin/credito/catalogos-solicitud`);
  }

  solicitarEnMostrador(servicioId: number, datos: SolicitudMostradorPayload): Observable<{ message: string; data: { scr_id: number; numero: string } }> {
    return this.http.post<{ message: string; data: { scr_id: number; numero: string } }>(
      `${this.api}/admin/servicios/cobros/${servicioId}/credito`, datos);
  }

  aceptarEnMostrador(scrId: number): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/admin/credito/solicitudes/${scrId}/aceptar-mostrador`, {});
  }

  rechazarEnMostrador(scrId: number): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/admin/credito/solicitudes/${scrId}/rechazar-mostrador`, {});
  }

  /** Factura final a crédito: el mismo endpoint de la factura del servicio, sin medios de pago. */
  generarFacturaCredito(servicioId: number): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/admin/servicios/cobros/${servicioId}/factura/generar`, {});
  }
}
