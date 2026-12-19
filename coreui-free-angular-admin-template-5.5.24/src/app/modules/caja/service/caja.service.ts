import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { map } from 'rxjs/operators';
import { environment } from '../../../../environments/environment';
import {
  AperturaCaja, ArqueoPayload, DetalleTurno, EstadoCaja, FiltrosHistorial, PaginaHistorial,
} from '../models/caja.model';

/** Caja del turno: apertura, arqueo, cierre e historial (admin/caja). */
@Injectable({ providedIn: 'root' })
export class CajaService {
  private readonly api = `${environment.apiUrl}/admin/caja`;

  constructor(private http: HttpClient) {}

  estado(): Observable<EstadoCaja> {
    return this.http.get<{ data: EstadoCaja }>(`${this.api}/estado`).pipe(map((r) => r.data));
  }

  abrir(cajaId: number, montoInicial: number, observacion: string): Observable<{ message: string; data: AperturaCaja }> {
    return this.http.post<{ message: string; data: AperturaCaja }>(`${this.api}/abrir`, {
      caja_id: cajaId, monto_inicial: montoInicial, observacion: observacion || null,
    });
  }

  arquear(aperturaId: number, datos: ArqueoPayload): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/aperturas/${aperturaId}/arqueo`, datos);
  }

  cerrar(aperturaId: number, datos: ArqueoPayload): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/aperturas/${aperturaId}/cerrar`, datos);
  }

  historial(filtros: FiltrosHistorial): Observable<PaginaHistorial> {
    let params = new HttpParams();
    Object.entries(filtros).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== '') params = params.set(k, String(v));
    });
    return this.http.get<PaginaHistorial>(`${this.api}/aperturas`, { params });
  }

  detalle(aperturaId: number): Observable<DetalleTurno> {
    return this.http.get<{ data: DetalleTurno }>(`${this.api}/aperturas/${aperturaId}`).pipe(map((r) => r.data));
  }
}
