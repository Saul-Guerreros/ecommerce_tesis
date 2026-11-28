import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ToastrService } from 'ngx-toastr';
import { Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import {
  BadgeModule, ButtonModule, CardModule, FormModule, ModalModule, SpinnerModule, TableModule,
} from '@coreui/angular';
import { EstadoOption, FeEstadoOption, Venta } from '../models/venta.model';
import { VentasService } from '../service/ventas.service';
import { VerVentaComponent } from '../ver-venta/ver-venta.component';

import { FormNotaCreditoVentaComponent } from '../../notas-credito-venta/form-nota-credito-venta/form-nota-credito-venta.component';
import { NotaCreditoVenta } from '../../notas-credito-venta/models/nota-credito-venta.model';
import { NotasCreditoVentaService } from '../../notas-credito-venta/service/notas-credito-venta.service';

@Component({
  selector: 'app-list-venta',
  standalone: true,
  imports: [
    CommonModule, FormsModule, CardModule, TableModule, ButtonModule,
    BadgeModule, SpinnerModule, FormModule, ModalModule, VerVentaComponent,FormNotaCreditoVentaComponent,
  ],
  templateUrl: './list-venta.component.html',
})
export class ListVentaComponent implements OnInit {
  ventas: Venta[] = [];
  estados: EstadoOption[] = [];
  feEstados: FeEstadoOption[] = [];
  cargando = false;
  cargandoVer = false;

  search = '';
  filtroEstado = '';
  filtroFe = '';
  filtroDesde = '';
  filtroHasta = '';

  private searchSubject = new Subject<string>();

  // Paginación (server-side)
  currentPage = 1;
  lastPage = 1;
  perPage = 25;
  total = 0;

  verModalVisible = false;
  ventaSeleccionada: Venta | null = null;

  anularModalVisible = false;
  ventaAAnular: Venta | null = null;
  motivoAnulacion = '';
  anulando = false;

  // Ids con un reintento de factura electronica en curso (evita doble clic).
  reintentando = new Set<number>();

  //Miembros para la Nota Crédito Venta
  notasCredito: NotaCreditoVenta[] = [];
  ncFormVisible = false;
  ncVenId: number | null = null;
  

  constructor(
    private service: VentasService,
    private ncService: NotasCreditoVentaService,
    private toastr: ToastrService) {}

  ngOnInit(): void {
    this.cargar();

    this.service.getConfig().subscribe({
      next: (res) => {
        this.estados = res.estados;
        this.feEstados = res.fe_estados ?? [];
      },
      error: () => {},
    });

    this.searchSubject
      .pipe(debounceTime(400), distinctUntilChanged())
      .subscribe(() => this.cargar(1));
  }

  onSearchChange(): void {
    this.searchSubject.next(this.search);
  }

  /** Sin argumento recarga la página actual (tras anular, reintentar o emitir NC). */
  cargar(page: number = this.currentPage): void {
    this.cargando = true;

    this.service
      .getPaginado({
        search: this.search,
        estado: this.filtroEstado,
        fe_estado: this.filtroFe,
        desde: this.filtroDesde,
        hasta: this.filtroHasta,
      }, page, this.perPage)
      .subscribe({
        next: (res) => {
          // Si la página quedó vacía (p. ej. por un filtro), retrocede una.
          if (res.data.length === 0 && res.meta.current_page > 1) {
            this.cargar(res.meta.current_page - 1);
            return;
          }
          this.ventas      = res.data;
          this.currentPage = res.meta.current_page;
          this.lastPage    = res.meta.last_page;
          this.total       = res.meta.total;
          this.cargando    = false;
        },
        error: () => {
          this.toastr.error('No se pudieron cargar las facturas de venta', 'Error');
          this.cargando = false;
        },
      });
  }

  limpiarFiltros(): void {
    this.search = '';
    this.filtroEstado = '';
    this.filtroFe = '';
    this.filtroDesde = '';
    this.filtroHasta = '';
    this.cargar(1);
  }

  /** Cambiar un filtro siempre vuelve a la página 1. */
  filtrar(): void {
    this.cargar(1);
  }

  cambiarPagina(page: number): void {
    if (page < 1 || page > this.lastPage || page === this.currentPage) return;
    this.cargar(page);
  }

  /** Ventana de máximo 5 páginas alrededor de la actual. */
  get paginasVisibles(): number[] {
    const ventana = 5;
    let inicio = Math.max(1, this.currentPage - Math.floor(ventana / 2));
    const fin = Math.min(this.lastPage, inicio + ventana - 1);
    inicio = Math.max(1, fin - ventana + 1);
    return Array.from({ length: fin - inicio + 1 }, (_, i) => inicio + i);
  }

  /**
   * El listado no trae el detalle (seria N+1 de lineas para nada): se
   * pide la factura completa recien al abrir el modal.
   */
  abrirVer(v: Venta): void {
    this.cargandoVer = true;

    this.service.getById(v.ven_id).subscribe({
      next: (completa) => {
        this.ventaSeleccionada = completa;
        this.verModalVisible = true;
        this.cargandoVer = false;
        this.cargarNotasCredito(completa.ven_id);
      },
      error: () => {
        this.toastr.error('No se pudo cargar el detalle de la factura', 'Error');
        this.cargandoVer = false;
      },
    });
  }

  // Se dispara desde el listado o desde el footer del modal Ver.
  pedirAnular(v: Venta): void {
    this.ventaAAnular = v;
    this.motivoAnulacion = '';
    this.anularModalVisible = true;
  }

  cancelarAnular(): void {
    this.anularModalVisible = false;
    this.ventaAAnular = null;
  }

  confirmarAnular(): void {
    if (!this.ventaAAnular || this.anulando) return;

    this.anulando = true;

    this.service.anular(this.ventaAAnular.ven_id, this.motivoAnulacion).subscribe({
      next: (res) => {
        this.toastr.success(res?.message ?? 'Factura anulada', 'Éxito');
        this.anularModalVisible = false;
        this.verModalVisible = false;
        this.anulando = false;
        this.cargar();
      },
      error: (err) => {
        this.toastr.error(err?.error?.message ?? 'No se pudo anular la factura', 'Error');
        this.anulando = false;
      },
    });
  }

  // ---------- Factura electronica ----------

  /** Abre el KuDE (PDF) en otra pestaña. Viaja con el JWT, por eso se pide como Blob. */
  abrirKude(v: Venta): void {
    this.service.kude(v.ven_id).subscribe({
      next: (blob) => this.service.abrirPdf(blob, `${v.ven_nrodoc}.pdf`),
      error: async (err) =>
        this.toastr.error(await this.service.mensajeDeError(err, 'No se pudo abrir el KuDE'), 'Error'),
    });
  }

  /** El XML es el documento con valor legal: se descarga, no se muestra. */
  descargarXml(v: Venta): void {
    this.service.xml(v.ven_id).subscribe({
      next: (blob) => this.service.descargar(blob, `${v.ven_nrodoc}.xml`),
      error: async (err) =>
        this.toastr.error(await this.service.mensajeDeError(err, 'No se pudo descargar el XML'), 'Error'),
    });
  }

  /**
   * Solo encola el reintento: la declaracion corre en segundo plano. Se
   * recarga a los pocos segundos para mostrar el resultado.
   */
  reintentarFe(v: Venta): void {
    if (this.reintentando.has(v.ven_id)) return;

    this.reintentando.add(v.ven_id);

    this.service.reintentarFe(v.ven_id).subscribe({
      next: (res) => {
        this.toastr.info(res?.message ?? 'Reintento en curso', 'Facturación electrónica');

        setTimeout(() => {
          this.reintentando.delete(v.ven_id);
          this.cargar();
          this.refrescarVer(v.ven_id);
        }, 4000);
      },
      error: (err) => {
        this.toastr.error(err?.error?.message ?? 'No se pudo reintentar', 'Error');
        this.reintentando.delete(v.ven_id);
      },
    });
  }

  /** Si el modal Ver esta abierto con esa factura, trae su estado actualizado. */
  private refrescarVer(id: number): void {
    if (!this.verModalVisible || this.ventaSeleccionada?.ven_id !== id) return;

    this.service.getById(id).subscribe({
      next: (completa) => (this.ventaSeleccionada = completa),
      error: () => {},
    });
  }

  colorFe(estado: number): string {
    if (estado === 2) return 'success';
    if (estado === 3) return 'danger';
    return 'warning';
  }

  textoFe(estado: number): string {
    if (estado === 2) return 'Enviada';
    if (estado === 3) return 'Rechazada';
    return 'Pendiente';
  }

  esPrueba(v: Venta): boolean {
    return v.fe?.ambiente === 'simulado';
  }

  puedeReintentar(v: Venta): boolean {
    return v.ven_estado !== 9 && v.fe?.estado === 1;
  }

  /**
   * Una factura aprobada ante la DNIT (o en proceso) no se anula desde aca:
   * se corrige con una nota de credito. El backend lo aplica igual; esto
   * solo evita mostrar un boton que siempre fallaria.
   */
  puedeAnular(v: Venta): boolean {
    return v.ven_estado !== 9
      && !v.fe?.bloquea_anulacion
      && !(v.nc_vigentes && v.nc_vigentes > 0);
  }

  colorEstado(estado: number): string {
    if (estado === 9) return 'secondary';
    if (estado === 2) return 'info';
    return 'success';
  }

  textoEstado(estado: number): string {
    const encontrado = this.estados.find((e) => e.valor === estado);
    return encontrado?.descripcion ?? '—';
  }

  identificacion(v: Venta): string {
    return v.ven_ruc ? `RUC ${v.ven_ruc}` : `CI ${v.ven_ci}`;
  }

    private cargarNotasCredito(venId: number): void {
    this.ncService.getPorFactura(venId).subscribe({
      next: (res) => (this.notasCredito = res),
      error: () => (this.notasCredito = []),
    });
  }

  abrirNuevaNotaCredito(v: Venta): void {
    this.ncVenId = v.ven_id;
    this.ncFormVisible = true;
  }

  /** Tras emitir la NC cambia el saldo de la factura: se recarga todo. */
  notaCreditoGuardada(): void {
    this.cargar();
    if (this.ncVenId) this.cargarNotasCredito(this.ncVenId);
  }

}

