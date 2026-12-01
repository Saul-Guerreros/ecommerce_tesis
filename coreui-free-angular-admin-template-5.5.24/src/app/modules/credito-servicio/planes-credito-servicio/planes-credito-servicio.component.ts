import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ToastrService } from 'ngx-toastr';
import {
  BadgeModule, ButtonModule, CardModule, FormModule, ModalModule, SpinnerModule, TableModule,
} from '@coreui/angular';
import { PlanCuotaServicio } from '../models/credito-servicio.model';
import { CreditoServicioService } from '../service/credito-servicio.service';

/**
 * Planes de cuotas del crédito de servicio técnico.
 *
 * Cambiar un plan no altera las solicitudes ya generadas: cada solicitud
 * congela cuotas y recargo. Por eso no se borran, se desactivan.
 */
@Component({
  selector: 'app-planes-credito-servicio',
  standalone: true,
  imports: [CommonModule, FormsModule, CardModule, TableModule, ButtonModule, BadgeModule, SpinnerModule, FormModule, ModalModule],
  templateUrl: './planes-credito-servicio.component.html',
})
export class PlanesCreditoServicioComponent implements OnInit {
  planes: PlanCuotaServicio[] = [];
  cargando = false;

  modalVisible = false;
  guardando = false;
  editandoId: number | null = null;
  form: Omit<PlanCuotaServicio, 'pcs_id'> = this.vacio();
  errores: Record<string, string[]> = {};

  /** Monto de ejemplo para previsualizar la cuota en el formulario. */
  ejemplo = 1000000;

  constructor(private service: CreditoServicioService, private toastr: ToastrService) {}

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.cargando = true;
    this.service.planes().subscribe({
      next: (p) => { this.planes = p; this.cargando = false; },
      error: () => { this.toastr.error('No se pudieron cargar los planes', 'Error'); this.cargando = false; },
    });
  }

  abrirNuevo(): void {
    this.editandoId = null;
    this.form = this.vacio();
    this.errores = {};
    this.modalVisible = true;
  }

  abrirEditar(p: PlanCuotaServicio): void {
    this.editandoId = p.pcs_id;
    this.form = { pcs_cantidad: p.pcs_cantidad, pcs_recargo_pct: p.pcs_recargo_pct, pcs_monto_min: p.pcs_monto_min, pcs_estado: p.pcs_estado };
    this.errores = {};
    this.modalVisible = true;
  }

  guardar(): void {
    if (this.guardando) return;
    this.guardando = true;
    this.errores = {};

    const peticion = this.editandoId
      ? this.service.actualizarPlan(this.editandoId, this.form)
      : this.service.crearPlan(this.form);

    peticion.subscribe({
      next: (res) => {
        this.toastr.success(res.message, 'Planes de crédito');
        this.guardando = false;
        this.modalVisible = false;
        this.cargar();
      },
      error: (err) => {
        this.guardando = false;
        this.errores = err?.error?.errors ?? {};
        this.toastr.error(err?.error?.message ?? 'No se pudo guardar el plan', 'Error');
      },
    });
  }

  /** Mismo cálculo que el backend (PlanCuotaServicio::montoCuota). */
  cuotaEjemplo(cantidad: number, recargo: number): number {
    if (!cantidad) return 0;
    return Math.round(Math.round(this.ejemplo * (1 + (recargo || 0) / 100)) / cantidad);
  }

  formatoGs(v: number | null | undefined): string {
    return Math.round(Number(v ?? 0)).toLocaleString('es-PY');
  }

  private vacio(): Omit<PlanCuotaServicio, 'pcs_id'> {
    return { pcs_cantidad: 3, pcs_recargo_pct: 0, pcs_monto_min: 0, pcs_estado: true };
  }
}
