import { Component, EventEmitter, Input, OnChanges, OnInit, Output, SimpleChanges } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ToastrService } from 'ngx-toastr';
import {
  AlertModule, ButtonModule, FormModule, ModalModule, SpinnerModule,
} from '@coreui/angular';
import { AvisoCajaComponent } from '../../caja/aviso-caja.component';

import {
  CuentaCobrarDetalle, DeclaracionCuota, MetodoPagoOption, ReciboCuota,
} from '../models/cuenta-por-cobrar.model';
import { CuentasPorCobrarService } from '../service/cuentas-por-cobrar.service';

/**
 * Modal «Registrar cobro» de la tarjeta Pago.
 *
 * Tercer y último paso: acá entra la plata. El cobro se aplica contra un
 * recibo YA EMITIDO, que en su detalle dice qué cuotas cubre; al
 * registrarlo esas cuotas quedan COBRADAS y la declaración del cliente se
 * confirma.
 *
 * Por qué NO hay campo de monto, a diferencia de «Realizar cobro» de un
 * pedido: en el pago de cuotas no existen los pagos parciales. El importe
 * es el total del recibo, que se armó sumando las cuotas. Si lo que
 * ingresó fue menos, no se cobra la diferencia: se anula el recibo y se
 * rechaza el comprobante para que el cliente declare de nuevo.
 */
@Component({
  selector: 'app-registrar-cobro-cuota',
  standalone: true,
  imports: [
    CommonModule, ReactiveFormsModule, ModalModule, ButtonModule,
    FormModule, AlertModule, SpinnerModule, AvisoCajaComponent,
  ],
  templateUrl: './registrar-cobro-cuota.component.html',
})
export class RegistrarCobroCuotaComponent implements OnInit, OnChanges {
  @Input() visible = false;
  @Input() recibo: ReciboCuota | null = null;

  /** Sirve para precargar el formulario con lo que declaró el cliente. */
  @Input() declaracion: DeclaracionCuota | null = null;

  @Output() visibleChange = new EventEmitter<boolean>();
  @Output() guardado = new EventEmitter<CuentaCobrarDetalle>();

  form!: FormGroup;
  metodos: MetodoPagoOption[] = [];
  guardando = false;

  constructor(
    private fb: FormBuilder,
    private service: CuentasPorCobrarService,
    private toastr: ToastrService,
  ) {
    this.form = this.fb.group({
      rec_mpaid: [null as number | null, Validators.required],
      rec_fecha: ['', Validators.required],
      rec_nrotrx: [''],
      rec_banco: [''],
      rec_observ: [''],
      confirma_monto: [false, [Validators.requiredTrue]],
    });
  }

  ngOnInit(): void {
    this.service.getConfigGestion().subscribe({
      next: (res) => (this.metodos = res.metodos),
      error: () => this.toastr.error('No se pudieron cargar los métodos de pago', 'Error'),
    });
  }

  /**
   * Se precarga con lo que declaró el cliente cuando el pago vino por un
   * solo medio: con pago dividido no hay "un" método que proponer y el
   * admin elige con qué lo asienta.
   */
  ngOnChanges(changes: SimpleChanges): void {
    if (!(changes['visible'] || changes['recibo']) || !this.visible || !this.recibo) {
      return;
    }

    const unico = this.declaracion && !this.declaracion.dividido
      ? this.declaracion.medios[0]
      : null;

    this.form.reset({
      rec_mpaid: unico?.metodo.mpa_id ?? null,
      rec_fecha: this.hoyLocal(),
      rec_nrotrx: unico?.declarado.nro_transaccion ?? '',
      rec_banco: unico?.declarado.banco ?? '',
      rec_observ: '',
      confirma_monto: false,
    });
  }

  /** Fecha local (Paraguay) en YYYY-MM-DD; toISOString() daría la fecha UTC. */
  private hoyLocal(): string {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  // ---------- Estado derivado ----------

  get monto(): number {
    return this.recibo?.monto ?? 0;
  }

  get numerosDeCuota(): string {
    return (this.recibo?.cuotas ?? []).map((q) => `N° ${q.numero}`).join(', ');
  }

  get puedeGuardar(): boolean {
    return this.form.valid && !this.guardando && !!this.recibo;
  }

  campoInvalido(campo: string): boolean {
    const control = this.form.get(campo);
    return !!control && control.invalid && (control.dirty || control.touched);
  }

  errorBackend(campo: string): string | null {
    return this.form.get(campo)?.errors?.['backend'] ?? null;
  }

  // ---------- Acciones ----------

  cobrar(): void {
    if (!this.recibo || !this.puedeGuardar) {
      this.form.markAllAsTouched();
      return;
    }

    this.guardando = true;
    const valor = this.form.value;

    this.service
      .registrarCobro(this.recibo.rec_id, {
        rec_mpaid: Number(valor.rec_mpaid),
        rec_fecha: valor.rec_fecha,
        rec_nrotrx: valor.rec_nrotrx || null,
        rec_banco: valor.rec_banco || null,
        rec_observ: valor.rec_observ || null,
        confirma_monto: true,
      })
      .subscribe({
        next: (res) => {
          this.toastr.success(res.message, 'Cobro registrado');
          this.guardado.emit(res.data);
          this.guardando = false;
          this.cerrar();
        },
        error: (err) => {
          this.guardando = false;
          this.mostrarErrores(err, 'No se pudo registrar el cobro');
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