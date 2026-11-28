import { Component, EventEmitter, Input, OnChanges, OnInit, Output, SimpleChanges } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ToastrService } from 'ngx-toastr';
import {
  AlertModule, ButtonModule, FormModule, ModalModule, SpinnerModule,
} from '@coreui/angular';

import {
  CuentaCobrarDetalle, MedioDeclarado, MotivoRechazo,
} from '../models/cuenta-por-cobrar.model';
import { CuentasPorCobrarService } from '../service/cuentas-por-cobrar.service';

/**
 * Modal «Rechazar pago» de una cuota.
 *
 * El detalle que se escriba acá lo ve el cliente en su sección "Mis
 * Cuotas", así que el texto tiene que explicar qué corregir: la cuota
 * sigue pendiente y él vuelve a declarar el pago desde ahí.
 *
 * A diferencia del rechazo de un pedido no se carga el monto verificado:
 * en el pago de cuotas no hay pagos parciales, así que no existe el caso
 * "cobro la diferencia". O el comprobante cubre el total o se rechaza.
 */
@Component({
  selector: 'app-rechazar-pago-cuota',
  standalone: true,
  imports: [
    CommonModule, ReactiveFormsModule, ModalModule, ButtonModule,
    FormModule, AlertModule, SpinnerModule,
  ],
  templateUrl: './rechazar-pago-cuota.component.html',
})
export class RechazarPagoCuotaComponent implements OnInit, OnChanges {
  @Input() visible = false;
  @Input() medio: MedioDeclarado | null = null;

  @Output() visibleChange = new EventEmitter<boolean>();
  @Output() guardado = new EventEmitter<CuentaCobrarDetalle>();

  form!: FormGroup;
  motivos: MotivoRechazo[] = [];
  guardando = false;

  constructor(
    private fb: FormBuilder,
    private service: CuentasPorCobrarService,
    private toastr: ToastrService,
  ) {
    this.form = this.fb.group({
      motivo_id: [null as number | null, Validators.required],
      detalle: [''],
    });
  }

  ngOnInit(): void {
    // Los motivos vienen ya filtrados por ámbito desde la API: el modal
    // del comprobante no debe ofrecer los del cheque.
    this.service.getConfigGestion().subscribe({
      next: (res) => (this.motivos = res.motivos_rechazo),
      error: () => this.toastr.error('No se pudieron cargar los motivos', 'Error'),
    });
  }

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['visible'] || changes['medio']) && this.visible && this.medio) {
      this.form.reset({ motivo_id: null, detalle: '' });
    }
  }

  // ---------- Estado derivado ----------

  get motivoSeleccionado(): MotivoRechazo | undefined {
    const id = this.form.get('motivo_id')?.value;
    return this.motivos.find((m) => m.mrp_id === id);
  }

  get detalleObligatorio(): boolean {
    return !!this.motivoSeleccionado?.mrp_requdet;
  }

  get monto(): number {
    return this.medio?.monto ?? 0;
  }

  get puedeGuardar(): boolean {
    if (this.form.invalid || this.guardando) return false;
    if (this.detalleObligatorio && !String(this.form.get('detalle')?.value ?? '').trim()) return false;
    return true;
  }

  /** Sugerencia de texto para el cliente según el motivo elegido. */
  onMotivoChange(): void {
    const control = this.form.get('detalle');

    if (!control?.value && this.motivoSeleccionado) {
      control?.setValue(this.motivoSeleccionado.mrp_descri);
    }
  }

  errorBackend(campo: string): string | null {
    return this.form.get(campo)?.errors?.['backend'] ?? null;
  }

  // ---------- Acciones ----------

  rechazar(): void {
    if (!this.medio || !this.puedeGuardar) {
      this.form.markAllAsTouched();
      return;
    }

    this.guardando = true;

    this.service
      .rechazarPago(this.medio.cpm_id, {
        motivo_id: Number(this.form.value.motivo_id),
        detalle: this.form.value.detalle || null,
      })
      .subscribe({
        next: (res) => {
          this.toastr.success(res.message, 'Pago rechazado');
          this.guardado.emit(res.data);
          this.guardando = false;
          this.cerrar();
        },
        error: (err) => {
          this.guardando = false;
          this.mostrarErrores(err, 'No se pudo rechazar el pago');
        },
      });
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