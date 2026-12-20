import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterModule } from '@angular/router';
import { ToastrService } from 'ngx-toastr';
import {
  AlertModule, BadgeModule, ButtonModule, CardModule, FormModule, GridModule, ModalModule, SpinnerModule, TableModule,
} from '@coreui/angular';
import { AuthService } from '../../auth/services/auth.service';
import {
  AperturaCaja, ArqueoPayload, CajaItem, Denominacion, DetalleTurno, FiltrosHistorial, MedioResumen,
} from './models/caja.model';
import { CajaService } from './service/caja.service';

type ModoArqueo = 'PARCIAL' | 'CIERRE';

/**
 * Caja del turno (RF-035): apertura, registro automático de los cobros,
 * arqueo y cierre.
 *
 * Los cobros no se cargan en esta pantalla: entran solos al turno cuando se
 * confirman en Pedidos, Cobros de servicios o Cuentas a cobrar. Sin una
 * caja abierta, esas pantallas rechazan los cobros presenciales.
 */
@Component({
  selector: 'app-caja',
  standalone: true,
  imports: [
    CommonModule, FormsModule, RouterModule, CardModule, TableModule, ButtonModule, BadgeModule,
    SpinnerModule, FormModule, ModalModule, GridModule, AlertModule,
  ],
  templateUrl: './caja.component.html',
})
export class CajaComponent implements OnInit {
  cargando = false;
  apertura: AperturaCaja | null = null;
  cajasDisponibles: CajaItem[] = [];
  cajas: CajaItem[] = [];
  denominaciones: Denominacion[] = [];

  // ---- Apertura ----
  formApertura = { caja_id: null as number | null, monto_inicial: 0 as number | null, observacion: '' };
  abriendo = false;
  erroresApertura: Record<string, string[]> = {};

  // ---- Arqueo / cierre ----
  modalArqueo = false;
  modo: ModoArqueo = 'PARCIAL';
  arqueoDe: AperturaCaja | null = null;
  porDenominacion = false;
  montoContado: number | null = null;
  cantidades: Record<number, number | null> = {};
  mediosDeclarados: { mpa_id: number; metodo: string; registrado: number; monto: number | null }[] = [];
  observacionArqueo = '';
  enviandoArqueo = false;
  erroresArqueo: Record<string, string[]> = {};

  // ---- Historial ----
  filtros: FiltrosHistorial = { desde: '', hasta: '', estado: '', caja_id: '', page: 1 };
  historial: AperturaCaja[] = [];
  paginas = 1;
  totalHistorial = 0;
  cargandoHistorial = false;

  // ---- Detalle ----
  modalDetalle = false;
  detalle: DetalleTurno | null = null;
  cargandoDetalle = false;

  constructor(private service: CajaService, private auth: AuthService, private toastr: ToastrService) {}

  ngOnInit(): void {
    this.cargarEstado();
    if (this.puedeVer) this.buscar();
  }

  get puedeOperar(): boolean {
    return this.auth.tienePermiso('caja.operar');
  }

  get puedeVer(): boolean {
    return this.auth.tienePermiso('caja.ver');
  }

  // ================================================================
  //  Estado y apertura
  // ================================================================

  cargarEstado(): void {
    this.cargando = true;
    this.service.estado().subscribe({
      next: (e) => {
        this.apertura = e.apertura;
        this.cajasDisponibles = e.cajas_disponibles;
        this.cajas = e.cajas;
        this.denominaciones = e.denominaciones;
        if (!this.formApertura.caja_id && this.cajasDisponibles.length === 1) {
          this.formApertura.caja_id = this.cajasDisponibles[0].caj_id;
        }
        this.cargando = false;
      },
      error: (err) => {
        this.cargando = false;
        this.toastr.error(err?.error?.message ?? 'No se pudo cargar el estado de la caja', 'Caja');
      },
    });
  }

  abrir(): void {
    if (this.abriendo) return;
    this.erroresApertura = {};

    if (!this.formApertura.caja_id) {
      this.erroresApertura = { caja_id: ['Seleccioná la caja que vas a abrir.'] };
      return;
    }

    this.abriendo = true;
    this.service.abrir(this.formApertura.caja_id, Number(this.formApertura.monto_inicial ?? 0), this.formApertura.observacion)
      .subscribe({
        next: (r) => {
          this.abriendo = false;
          this.toastr.success(r.message, 'Caja');
          this.formApertura = { caja_id: null, monto_inicial: 0, observacion: '' };
          this.cargarEstado();
          this.buscar();
        },
        error: (err) => {
          this.abriendo = false;
          this.erroresApertura = err?.error?.errors ?? {};
          this.toastr.error(err?.error?.message ?? 'No se pudo abrir la caja', 'Caja');
        },
      });
  }

  mediosNoEfectivo(medios: MedioResumen[] | undefined): MedioResumen[] {
    return (medios ?? []).filter((m) => !m.efectivo);
  }

  // ================================================================
  //  Arqueo y cierre
  // ================================================================

  abrirArqueo(modo: ModoArqueo, turno: AperturaCaja | null = this.apertura): void {
    if (!turno?.resumen) return;

    this.modo = modo;
    this.arqueoDe = turno;
    this.porDenominacion = false;
    this.montoContado = null;
    this.cantidades = {};
    this.denominaciones.forEach((d) => (this.cantidades[d.den_id] = null));
    this.mediosDeclarados = this.mediosNoEfectivo(turno.resumen.medios)
      .filter((m) => m.mpa_id !== null)
      .map((m) => ({ mpa_id: m.mpa_id as number, metodo: m.metodo, registrado: m.total, monto: m.total }));
    this.observacionArqueo = '';
    this.erroresArqueo = {};
    this.modalArqueo = true;
  }

  get esperado(): number {
    return this.arqueoDe?.resumen?.efectivo_esperado ?? 0;
  }

  get contado(): number {
    if (!this.porDenominacion) return Number(this.montoContado ?? 0);
    return this.denominaciones.reduce((suma, d) => suma + d.valor * Number(this.cantidades[d.den_id] ?? 0), 0);
  }

  get diferencia(): number {
    return Math.round(this.contado - this.esperado);
  }

  get hayDiferencia(): boolean {
    return Math.abs(this.diferencia) > 0.5;
  }

  get puedeEnviarArqueo(): boolean {
    const declarado = this.porDenominacion
      ? Object.values(this.cantidades).some((c) => Number(c ?? 0) > 0)
      : this.montoContado !== null && this.montoContado !== undefined && `${this.montoContado}` !== '';
    return declarado && (!this.hayDiferencia || this.observacionArqueo.trim().length > 0) && !this.enviandoArqueo;
  }

  enviarArqueo(): void {
    if (!this.arqueoDe || !this.puedeEnviarArqueo) return;

    if (this.modo === 'CIERRE' && !confirm('¿Cerrar la caja? Después del cierre no se registran más cobros en este turno.')) {
      return;
    }

    const datos: ArqueoPayload = {
      observacion: this.observacionArqueo.trim() || null,
      medios: this.mediosDeclarados.map((m) => ({ mpa_id: m.mpa_id, monto: Number(m.monto ?? 0) })),
    };

    if (this.porDenominacion) {
      datos.denominaciones = this.denominaciones
        .filter((d) => Number(this.cantidades[d.den_id] ?? 0) > 0)
        .map((d) => ({ den_id: d.den_id, cantidad: Number(this.cantidades[d.den_id]) }));
    } else {
      datos.monto_contado = Number(this.montoContado ?? 0);
    }

    this.enviandoArqueo = true;
    this.erroresArqueo = {};
    const id = this.arqueoDe.ape_id;
    const peticion = this.modo === 'CIERRE' ? this.service.cerrar(id, datos) : this.service.arquear(id, datos);

    peticion.subscribe({
      next: (r) => {
        this.enviandoArqueo = false;
        this.modalArqueo = false;
        this.toastr.success(r.message, this.modo === 'CIERRE' ? 'Cierre de caja' : 'Arqueo');
        this.cargarEstado();
        this.buscar();
        if (this.modalDetalle && this.detalle?.ape_id === id) this.verDetalle(id);
      },
      error: (err) => {
        this.enviandoArqueo = false;
        this.erroresArqueo = err?.error?.errors ?? {};
        this.toastr.error(err?.error?.message ?? 'No se pudo registrar el arqueo', 'Caja');
      },
    });
  }

  // ================================================================
  //  Historial y detalle
  // ================================================================

  buscar(pagina = 1): void {
    if (!this.puedeVer) return;
    this.filtros.page = pagina;
    this.cargandoHistorial = true;
    this.service.historial(this.filtros).subscribe({
      next: (r) => {
        this.historial = r.data;
        this.paginas = r.meta.last_page;
        this.totalHistorial = r.meta.total;
        this.filtros.page = r.meta.current_page;
        this.cargandoHistorial = false;
      },
      error: () => {
        this.cargandoHistorial = false;
        this.toastr.error('No se pudo cargar el historial de caja', 'Caja');
      },
    });
  }

  limpiarFiltros(): void {
    this.filtros = { desde: '', hasta: '', estado: '', caja_id: '', page: 1 };
    this.buscar();
  }

  verDetalle(id: number): void {
    if (!this.puedeVer) return;
    this.cargandoDetalle = true;
    this.modalDetalle = true;
    this.service.detalle(id).subscribe({
      next: (d) => { this.detalle = d; this.cargandoDetalle = false; },
      error: (err) => {
        this.cargandoDetalle = false;
        this.modalDetalle = false;
        this.toastr.error(err?.error?.message ?? 'No se pudo cargar el turno', 'Caja');
      },
    });
  }

  /** El administrador puede cerrar un turno olvidado desde el historial. */
  cerrarDesdeDetalle(): void {
    if (!this.detalle) return;
    this.abrirArqueo('CIERRE', this.detalle);
  }

  /** Reporte del turno para imprimir o guardar como PDF desde el navegador. */
  imprimir(): void {
    const d = this.detalle;
    if (!d) return;

    const gs = (v: number) => this.formatoGs(v);
    const esc = (v: string | null | undefined) =>
      String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string));

    const alCierre = d.resumen.al_cierre ? ' al cierre' : '';
    const post = d.resumen.anulados_post_cierre;
    const filasMedios = d.resumen.medios
      .map((m) => `<tr><td>${esc(m.metodo)}${m.efectivo ? ' (efectivo)' : ''}</td><td class="n">${m.cantidad}</td><td class="n">${gs(m.total)}</td></tr>`)
      .join('');
    const filasRecibos = d.recibos
      .map((r) => `<tr${r.estado === 0 ? ' class="anulado"' : ''}><td>${esc(r.cobrado_en)}</td><td>${esc(r.origen)} ${esc(r.referencia)}</td>`
        + `<td>${esc(r.factura)}</td><td>${esc(r.metodo)}</td><td class="n">${gs(r.monto)}</td>`
        + `<td>${r.estado === 0 ? 'Anulado' + (r.anulado_post_cierre ? ' después del cierre' : '') : 'Activo'}</td></tr>`)
      .join('');
    const filasArqueos = d.arqueos
      .map((a) => `<tr><td>${esc(a.fecha)}</td><td>${a.tipo === 'CIERRE' ? 'Cierre' : 'Parcial'}</td><td>${esc(a.usuario)}</td>`
        + `<td class="n">${gs(a.esperado)}</td><td class="n">${gs(a.contado)}</td><td class="n">${gs(a.diferencia)}</td><td>${esc(a.observacion)}</td></tr>`)
      .join('');

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>Caja ${esc(d.caja?.descripcion)} — turno ${d.ape_id}</title>
<style>body{font-family:Arial,sans-serif;font-size:12px;margin:24px}h1{font-size:18px;margin:0 0 4px}h2{font-size:14px;margin:18px 0 6px}
table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px 6px;text-align:left}.n{text-align:right}
.anulado td{color:#888;text-decoration:line-through}.kpi td{font-size:13px}</style></head><body>
<h1>Reporte de caja — turno N° ${d.ape_id}</h1>
<div>${esc(d.caja?.descripcion)} · ${esc(d.caja?.sucursal)} · Punto ${esc(d.caja?.punto)}</div>
<div>Abierta: ${esc(d.abierta_en)} por ${esc(d.usuario)} · Estado: ${d.estado === 'ABIERTA' ? 'Abierta' : 'Cerrada'}</div>
${d.cierre ? `<div>Cerrada: ${esc(d.cierre.fecha)} por ${esc(d.cierre.usuario)}</div>` : ''}
<h2>Resumen</h2><table class="kpi"><tr><td>Fondo inicial</td><td class="n">${gs(d.resumen.fondo_inicial)}</td></tr>
<tr><td>Efectivo cobrado</td><td class="n">${gs(d.resumen.efectivo_cobrado)}</td></tr>
<tr><td><b>Efectivo esperado${alCierre}</b></td><td class="n"><b>${gs(d.resumen.efectivo_esperado)}</b></td></tr>
<tr><td>Otros medios${alCierre}</td><td class="n">${gs(d.resumen.otros_medios)}</td></tr>
${d.cierre ? `<tr><td>Efectivo declarado al cierre</td><td class="n">${gs(d.cierre.declarado)}</td></tr>
<tr><td><b>Diferencia de cierre</b></td><td class="n"><b>${gs(d.cierre.diferencia)}</b></td></tr>` : ''}</table>
${post?.cantidad ? `<p><i>${post.cantidad} cobro(s) por Gs. ${gs(post.total)} se anularon después del cierre; los montos son los del cierre.</i></p>` : ''}
<h2>Por medio de pago</h2><table><tr><th>Medio</th><th class="n">Cobros</th><th class="n">Total Gs.</th></tr>${filasMedios || '<tr><td colspan="3">Sin cobros</td></tr>'}</table>
<h2>Cobros del turno</h2><table><tr><th>Fecha</th><th>Origen</th><th>Factura</th><th>Medio</th><th class="n">Monto Gs.</th><th>Estado</th></tr>${filasRecibos || '<tr><td colspan="6">Sin cobros</td></tr>'}</table>
<h2>Arqueos</h2><table><tr><th>Fecha</th><th>Tipo</th><th>Usuario</th><th class="n">Esperado</th><th class="n">Contado</th><th class="n">Diferencia</th><th>Observación</th></tr>${filasArqueos || '<tr><td colspan="7">Sin arqueos</td></tr>'}</table>
<script>window.onload=function(){window.print()}</script></body></html>`;

    const ventana = window.open('', '_blank');
    if (!ventana) {
      this.toastr.warning('El navegador bloqueó la ventana del reporte: permití las ventanas emergentes.', 'Caja');
      return;
    }
    ventana.document.open();
    ventana.document.write(html);
    ventana.document.close();
  }

  // ---------- Formato ----------

  formatoGs(v: number | null | undefined): string {
    return Math.round(Number(v ?? 0)).toLocaleString('es-PY');
  }

  colorDiferencia(v: number | null | undefined): string {
    const n = Number(v ?? 0);
    if (Math.abs(n) <= 0.5) return 'success';
    return n > 0 ? 'warning' : 'danger';
  }

  textoDiferencia(v: number | null | undefined): string {
    const n = Number(v ?? 0);
    if (Math.abs(n) <= 0.5) return 'Sin diferencia';
    return `${n > 0 ? 'Sobrante' : 'Faltante'} Gs. ${this.formatoGs(Math.abs(n))}`;
  }

  paginasLista(): number[] {
    return Array.from({ length: this.paginas }, (_, i) => i + 1);
  }
}
