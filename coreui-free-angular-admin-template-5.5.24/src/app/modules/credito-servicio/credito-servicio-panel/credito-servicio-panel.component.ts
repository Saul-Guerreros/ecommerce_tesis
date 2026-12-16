import { Component, EventEmitter, Input, OnChanges, Output, SimpleChanges } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterModule } from '@angular/router';
import { ToastrService } from 'ngx-toastr';
import { Observable } from 'rxjs';
import { BadgeModule, ButtonModule, FormModule, ModalModule, SpinnerModule } from '@coreui/angular';
import {
  CatalogosSolicitudCredito, CreditoServicioEstado, SolicitudMostradorPayload,
} from '../models/credito-servicio.model';
import { CreditoServicioService } from '../service/credito-servicio.service';

/**
 * Sección "Crédito" dentro de los pagos del servicio técnico.
 *
 *   Sin solicitud      -> planes disponibles y [Solicitar crédito en el local]
 *   En evaluación      -> estado + enlace a Gestión de créditos
 *   Aprobada           -> [El cliente aceptó] / [El cliente rechazó] (firma en el local)
 *   Aceptada           -> [Generar factura a crédito]
 *   Facturada          -> aviso; las cuotas se cobran desde Cuentas a cobrar
 *
 * Las reglas las aplica el backend; acá solo se muestran los botones que
 * el backend habilita.
 */
@Component({
  selector: 'app-credito-servicio-panel',
  standalone: true,
  imports: [CommonModule, FormsModule, RouterModule, BadgeModule, ButtonModule, FormModule, ModalModule, SpinnerModule],
  templateUrl: './credito-servicio-panel.component.html',
})
export class CreditoServicioPanelComponent implements OnChanges {
  @Input() solicitudId: number | null = null;
  /** Cambia cuando la sección Pagos se relee: el panel se relee también. */
  @Input() refresco = 0;
  /** Se emitió la factura o cambió el crédito: la sección Pagos se relee. */
  @Output() actualizado = new EventEmitter<void>();

  estado: CreditoServicioEstado | null = null;
  cargando = false;
  procesando = false;

  // Formulario de mostrador
  formVisible = false;
  catalogos: CatalogosSolicitudCredito | null = null;
  form: SolicitudMostradorPayload = this.vacio();
  errores: Record<string, string[]> = {};

  constructor(private service: CreditoServicioService, private toastr: ToastrService) {}

  ngOnChanges(cambios: SimpleChanges): void {
    if (cambios['solicitudId'] || cambios['refresco']) {
      this.cargar();
    }
  }

  cargar(): void {
    if (!this.solicitudId) { this.estado = null; return; }
    this.cargando = true;
    this.service.estado(this.solicitudId).subscribe({
      next: (e) => { this.estado = e; this.cargando = false; },
      error: () => { this.estado = null; this.cargando = false; },
    });
  }

  /** Mostrar la sección: hay algo que hacer o que informar sobre el crédito. */
  get visible(): boolean {
    const e = this.estado;
    return !!e && (e.permitido || !!e.solicitud || e.factura_a_credito);
  }

  // ---------- Solicitud en el local ----------

  abrirFormulario(): void {
    if (!this.estado) return;
    this.form = this.vacio();
    this.form.scr_cedula = this.estado.perfil.scr_cedula ?? '';
    this.form.scr_nombre = this.estado.perfil.scr_nombre ?? '';
    this.form.scr_apelli = this.estado.perfil.scr_apelli ?? '';
    this.form.scr_fechna = this.estado.perfil.scr_fechna ?? '';
    this.form.cuotas = this.estado.planes[0]?.cantidad ?? null;
    this.errores = {};
    this.formVisible = true;

    if (!this.catalogos) {
      this.service.catalogos().subscribe({
        next: (c) => {
          this.catalogos = c;
          this.asegurarReferencias();
        },
        error: () => this.toastr.error('No se pudieron cargar los catálogos del formulario', 'Error'),
      });
    } else {
      this.asegurarReferencias();
    }
  }

  agregarReferencia(): void {
    if (this.form.referencias.length < 5) {
      this.form.referencias.push({ scf_nombre: '', scf_celula: '', scf_relaci: '' });
    }
  }

  quitarReferencia(i: number): void {
    if (this.form.referencias.length > (this.catalogos?.minimo_referencias ?? 2)) {
      this.form.referencias.splice(i, 1);
    }
  }

  enviarSolicitud(): void {
    if (!this.solicitudId || this.procesando) return;
    this.procesando = true;
    this.errores = {};

    const datos: SolicitudMostradorPayload = {
      ...this.form,
      scr_email: this.form.scr_email || null,
      // Sin casa propia no se envían los datos del servicio ANDE/ESSAP.
      scr_sertit: this.form.scr_tipviv === 'PROPIA' ? (this.form.scr_sertit || null) : null,
      scr_relsti: this.form.scr_tipviv === 'PROPIA' ? (this.form.scr_relsti || null) : null,
    };

    this.service.solicitarEnMostrador(this.solicitudId, datos).subscribe({
      next: (res) => {
        this.toastr.success(res.message, 'Crédito');
        this.procesando = false;
        this.formVisible = false;
        this.cargar();
        this.actualizado.emit();
      },
      error: (err) => {
        this.procesando = false;
        this.errores = err?.error?.errors ?? {};
        this.toastr.error(err?.error?.message ?? 'No se pudo generar la solicitud', 'Error');
      },
    });
  }

  /** Primer error de un campo (las claves de referencias vienen como referencias.0.scf_nombre). */
  error(campo: string): string | null {
    return this.errores[campo]?.[0] ?? null;
  }

  get erroresGenerales(): string[] {
    return Object.values(this.errores).map((e) => e[0]);
  }

  // ---------- Respuesta del cliente y factura ----------

  aceptar(): void {
    this.accion(() => this.service.aceptarEnMostrador(this.estado!.solicitud!.scr_id));
  }

  rechazar(): void {
    if (!confirm('¿El cliente rechaza la oferta de crédito? La solicitud se anula y el servicio queda para cobrar al contado.')) return;
    this.accion(() => this.service.rechazarEnMostrador(this.estado!.solicitud!.scr_id));
  }

  generarFactura(): void {
    if (!confirm('¿Emitir la factura a crédito del servicio? Las cuotas pasan a Cuentas a cobrar.')) return;
    this.accion(() => this.service.generarFacturaCredito(this.solicitudId!));
  }

  private accion(peticion: () => Observable<{ message: string }>): void {
    if (this.procesando || !this.estado) return;
    this.procesando = true;
    peticion().subscribe({
      next: (res) => {
        this.toastr.success(res.message, 'Crédito');
        this.procesando = false;
        this.cargar();
        this.actualizado.emit();
      },
      error: (err) => {
        this.procesando = false;
        const errores = err?.error?.errors ? Object.values(err.error.errors as Record<string, string[]>).map((e) => e[0]) : [];
        this.toastr.error(errores[0] ?? err?.error?.message ?? 'No se pudo completar la acción', 'Error');
      },
    });
  }

  // ---------- Presentación ----------

  formatoGs(v: number | null | undefined): string {
    return Math.round(Number(v ?? 0)).toLocaleString('es-PY');
  }

  colorEstado(codigo: string): string {
    return ({ PENDIENTE: 'warning', EN_REVISION: 'info', APROBADA: 'success', ACEPTADA: 'primary', RECHAZADA: 'danger', ANULADA: 'secondary' } as Record<string, string>)[codigo] ?? 'secondary';
  }

  etiqueta(valor: string): string {
    return valor.charAt(0) + valor.slice(1).toLowerCase().replace(/_/g, ' ');
  }

  private asegurarReferencias(): void {
    const minimo = this.catalogos?.minimo_referencias ?? 2;
    while (this.form.referencias.length < minimo) {
      this.form.referencias.push({ scf_nombre: '', scf_celula: '', scf_relaci: '' });
    }
  }

  private vacio(): SolicitudMostradorPayload {
    return {
      scr_cedula: '', scr_nombre: '', scr_apelli: '', scr_fechna: '', scr_celula: '', scr_email: null,
      scr_ciuid: null, scr_barrio: '', scr_calle: '', scr_nrocasa: null, scr_referen: null,
      scr_estciv: '', scr_tprid: null, scr_proid: null, scr_tipviv: '', scr_sertit: null, scr_relsti: null,
      scr_empres: '', scr_dirlab: '', scr_tellab: '', scr_cargo: '', scr_ingres: null, scr_fecing: '',
      referencias: [],
      cuotas: null,
    };
  }
}
