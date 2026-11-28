import { Component, EventEmitter, Input, OnChanges, Output, SimpleChanges } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ToastrService } from 'ngx-toastr';
import {
  AlertModule, ButtonModule, FormModule, ModalModule, SpinnerModule,
} from '@coreui/angular';

import { CuentaCobrarDetalle, MedioDeclarado } from '../models/cuenta-por-cobrar.model';
import { CuentasPorCobrarService } from '../service/cuentas-por-cobrar.service';

/**
 * Modal «Validar comprobante» de una cuota.
 *
 * Primer paso del ciclo. El administrador abre el comprobante, lo compara
 * con el extracto del banco y confirma que cubre el monto que el cliente
 * declaró para ese medio. No salda la cuota ni mueve plata: sólo habilita
 * [Generar Recibo].
 *
 * La casilla de confirmación es obligatoria a propósito: de ella depende
 * que se emita un recibo y se dé una cuota por pagada, y un recibo emitido
 * sólo se corrige anulándolo.
 */
@Component({
  selector: 'app-validar-comprobante-cuota',
  standalone: true,
  imports: [
    CommonModule, ReactiveFormsModule, ModalModule, ButtonModule,
    FormModule, AlertModule, SpinnerModule,
  ],
  templateUrl: './validar-comprobante-cuota.component.html',
})
export class ValidarComprobanteCuotaComponent implements OnChanges {
  @Input() visible = false;
  @Input() medio: MedioDeclarado | null = null;

  @Output() visibleChange = new EventEmitter<boolean>();
  @Output() guardado = new EventEmitter<CuentaCobrarDetalle>();

  /** El rechazo se decide acá: es el momento en que se mira el comprobante. */
  @Output() rechazar = new EventEmitter<MedioDeclarado>();

  form!: FormGroup;
  guardando = false;
  descargando = false;

  constructor(
    private fb: FormBuilder,
    private service: CuentasPorCobrarService,
    private toastr: ToastrService,
  ) {
    this.form = this.fb.group({
      confirma_monto: [false, [Validators.requiredTrue]],
      observacion: [''],
    });
  }

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['visible'] || changes['medio']) && this.visible && this.medio) {
      this.form.reset({ confirma_monto: false, observacion: '' });
    }
  }

  get monto(): number {
    return this.medio?.monto ?? 0;
  }

  get puedeGuardar(): boolean {
    return this.form.valid && !this.guardando;
  }

  errorBackend(campo: string): string | null {
    return this.form.get(campo)?.errors?.['backend'] ?? null;
  }

  // ---------- Comprobante ----------

  /**
   * Ver y descargar comparten la misma descarga por blob: la ruta del
   * comprobante exige token JWT, así que un <a href> directo daría 401.
   */
  verComprobante(): void {
    this.obtenerComprobante((blobUrl) => {
      window.open(blobUrl, '_blank');
      setTimeout(() => window.URL.revokeObjectURL(blobUrl), 60000);
    });
  }

  descargarComprobante(): void {
    this.obtenerComprobante((blobUrl) => {
      const enlace = document.createElement('a');
      enlace.href = blobUrl;
      enlace.download = this.medio?.comprobante?.archivo ?? 'comprobante';
      enlace.click();
      window.URL.revokeObjectURL(blobUrl);
    });
  }

  private obtenerComprobante(accion: (blobUrl: string) => void): void {
    if (!this.medio || this.descargando) return;

    this.descargando = true;

    this.service.comprobante(this.medio.cpm_id).subscribe({
      next: (blob) => {
        accion(window.URL.createObjectURL(blob));
        this.descargando = false;
      },
      error: () => {
        this.toastr.error('No se pudo obtener el comprobante', 'Error');
        this.descargando = false;
      },
    });
  }

  // ---------- Acciones ----------

  validar(): void {
    if (!this.medio || !this.puedeGuardar) {
      this.form.markAllAsTouched();
      return;
    }

    this.guardando = true;

    this.service
      .validarComprobante(this.medio.cpm_id, {
        confirma_monto: true,
        observacion: this.form.value.observacion || null,
      })
      .subscribe({
        next: (res) => {
          this.toastr.success(res.message, 'Comprobante validado');
          this.guardado.emit(res.data);
          this.guardando = false;
          this.cerrar();
        },
        error: (err) => {
          this.guardando = false;
          this.mostrarErrores(err, 'No se pudo validar el comprobante');
        },
      });
  }

  /** Cierra este modal y pide al contenedor que abra el de rechazo. */
  pedirRechazo(): void {
    if (!this.medio) return;

    const medio = this.medio;
    this.cerrar();
    this.rechazar.emit(medio);
  }

  cerrar(): void {
    this.visible = false;
    this.visibleChange.emit(false);
  }

  /** Vuelca los errores de validación de la API sobre el formulario. */
  private mostrarErrores(err: any, titulo: string): void {
    const errores = err?.error?.errors;

    if (errores) {
      Object.entries(errores).forEach(([campo, mensajes]) => {
        this.form.get(campo)?.setErrors({ backend: (mensajes as string[])[0] });
      });
      this.toastr.error((Object.values(errores)[0] as string[])[0], titulo);
      return;
    }

    this.toastr.error(err?.error?.message ?? titulo, 'Error');
  }

  formatoGs(valor: number): string {
    return new Intl.NumberFormat('es-PY', { maximumFractionDigits: 0 }).format(valor ?? 0);
  }
}