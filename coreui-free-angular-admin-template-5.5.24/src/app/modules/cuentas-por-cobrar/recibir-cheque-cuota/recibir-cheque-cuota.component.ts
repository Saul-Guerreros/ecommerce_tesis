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
 * Modal «Confirmar recepción» del cheque de una cuota.
 *
 * Es el equivalente de validar el comprobante, pero con el papel en la
 * mano. A diferencia del cheque de un pedido NO descuenta stock ni
 * adelanta ningún estado: la mercadería ya se entregó. Lo único que
 * habilita es la emisión del recibo.
 */
@Component({
  selector: 'app-recibir-cheque-cuota',
  standalone: true,
  imports: [
    CommonModule, ReactiveFormsModule, ModalModule, ButtonModule,
    FormModule, AlertModule, SpinnerModule,
  ],
  templateUrl: './recibir-cheque-cuota.component.html',
})
export class RecibirChequeCuotaComponent implements OnChanges {
  @Input() visible = false;
  @Input() medio: MedioDeclarado | null = null;

  @Output() visibleChange = new EventEmitter<boolean>();
  @Output() guardado = new EventEmitter<CuentaCobrarDetalle>();

  /** Si al comparar contra el papel algo no coincide, se rechaza acá mismo. */
  @Output() rechazar = new EventEmitter<MedioDeclarado>();

  form!: FormGroup;
  guardando = false;

  constructor(
    private fb: FormBuilder,
    private service: CuentasPorCobrarService,
    private toastr: ToastrService,
  ) {
    this.form = this.fb.group({
      confirma: [false, [Validators.requiredTrue]],
      observacion: [''],
    });
  }

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['visible'] || changes['medio']) && this.visible && this.medio) {
      this.form.reset({ confirma: false, observacion: '' });
    }
  }

  get cheque() {
    return this.medio?.cheque ?? null;
  }

  get monto(): number {
    return this.medio?.monto ?? 0;
  }

  get puedeGuardar(): boolean {
    return this.form.valid && !this.guardando && !!this.cheque;
  }

  errorBackend(campo: string): string | null {
    return this.form.get(campo)?.errors?.['backend'] ?? null;
  }

  // ---------- Acciones ----------

  confirmar(): void {
    if (!this.medio || !this.puedeGuardar) {
      this.form.markAllAsTouched();
      return;
    }

    this.guardando = true;

    this.service
      .recibirCheque(this.medio.cpm_id, {
        confirma: true,
        observacion: this.form.value.observacion || null,
      })
      .subscribe({
        next: (res) => {
          this.toastr.success(res.message, 'Recepción confirmada');
          this.guardado.emit(res.data);
          this.guardando = false;
          this.cerrar();
        },
        error: (err) => {
          this.guardando = false;
          this.mostrarErrores(err, 'No se pudo confirmar la recepción');
        },
      });
  }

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