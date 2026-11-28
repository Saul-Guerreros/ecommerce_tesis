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
 * Modal «Rechazar cheque» de una cuota.
 *
 * Usa el catálogo del ámbito CHEQUE, que la API sirve aparte: ofrecer acá
 * «El comprobante es ilegible» no tendría sentido.
 *
 * Diferencia importante con el cheque de un pedido: acá rechazarlo NO
 * cancela nada. La deuda sigue viva, la cuota queda pendiente y el cliente
 * puede declarar otro pago desde "Mis Cuotas".
 */
@Component({
  selector: 'app-rechazar-cheque-cuota',
  standalone: true,
  imports: [
    CommonModule, ReactiveFormsModule, ModalModule, ButtonModule,
    FormModule, AlertModule, SpinnerModule,
  ],
  templateUrl: './rechazar-cheque-cuota.component.html',
})
export class RechazarChequeCuotaComponent implements OnInit, OnChanges {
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
      confirma: [false, [Validators.requiredTrue]],
    });
  }

  ngOnInit(): void {
    this.service.getConfigGestion().subscribe({
      next: (res) => (this.motivos = res.motivos_rechazo_cheque),
      error: () => this.toastr.error('No se pudieron cargar los motivos', 'Error'),
    });
  }

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['visible'] || changes['medio']) && this.visible && this.medio) {
      this.form.reset({ motivo_id: null, detalle: '', confirma: false });
    }
  }

  get cheque() {
    return this.medio?.cheque ?? null;
  }

  get motivoSeleccionado(): MotivoRechazo | undefined {
    const id = this.form.get('motivo_id')?.value;
    return this.motivos.find((m) => m.mrp_id === id);
  }

  get detalleObligatorio(): boolean {
    return !!this.motivoSeleccionado?.mrp_requdet;
  }

  get puedeGuardar(): boolean {
    if (this.form.invalid || this.guardando) return false;
    if (this.detalleObligatorio && !String(this.form.get('detalle')?.value ?? '').trim()) return false;
    return true;
  }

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
      .rechazarCheque(this.medio.cpm_id, {
        motivo_id: Number(this.form.value.motivo_id),
        detalle: this.form.value.detalle || null,
        confirma: true,
      })
      .subscribe({
        next: (res) => {
          this.toastr.success(res.message, 'Cheque rechazado');
          this.guardado.emit(res.data);
          this.guardando = false;
          this.cerrar();
        },
        error: (err) => {
          this.guardando = false;
          this.mostrarErrores(err, 'No se pudo rechazar el cheque');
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
}