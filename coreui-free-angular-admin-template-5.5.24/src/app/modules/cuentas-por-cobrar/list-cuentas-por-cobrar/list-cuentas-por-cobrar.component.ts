import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { ToastrService } from 'ngx-toastr';
import { Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import {
  BadgeModule, ButtonModule, CardModule, FormModule, SpinnerModule, TableModule,
} from '@coreui/angular';

import {
  ClienteOption, CuentaPorCobrar, TotalesCartera,
} from '../models/cuenta-por-cobrar.model';
import { CuentasPorCobrarService } from '../service/cuentas-por-cobrar.service';

/**
 * Bandeja de Cuentas a Cobrar.
 *
 * Igual que la bandeja de pedidos, es sólo lectura: al abrir una cuenta se
 * navega a su propia pantalla (/cuentas-por-cobrar/:id) en lugar de un
 * modal. El ciclo comprobante -> recibo -> cobro no cabe en un modal, y
 * una URL propia permite compartir el enlace y volver con el navegador.
 */
@Component({
  selector: 'app-list-cuentas-por-cobrar',
  standalone: true,
  imports: [
    CommonModule, FormsModule, CardModule, TableModule, ButtonModule,
    BadgeModule, SpinnerModule, FormModule,
  ],
  templateUrl: './list-cuentas-por-cobrar.component.html',
})
export class ListCuentasPorCobrarComponent implements OnInit {
  facturas: CuentaPorCobrar[] = [];
  clientes: ClienteOption[] = [];
  cargando = false;

  totales: TotalesCartera = { facturas: 0, saldo: 0, vencidas: 0 };

  search = '';
  filtroCliente: number | null = null;
  filtroEstado = 'pendientes';
  desde = '';
  hasta = '';

  private searchSubject = new Subject<string>();

  // Paginación (server-side)
  currentPage = 1;
  lastPage = 1;
  perPage = 25;
  total = 0;

  constructor(
    private service: CuentasPorCobrarService,
    private router: Router,
    private toastr: ToastrService,
    private ruta: ActivatedRoute,
  ) {}

  /** PEDIDO | SERVICIO | '' (todos). El menú "Cuotas de servicios" llega con ?origen=SERVICIO. */
  filtroOrigen = '';

  ngOnInit(): void {
    // Se suscribe a la query: entrar desde "Cuotas de servicios" o desde
    // "Cuentas a Cobrar" con la pantalla ya abierta cambia el filtro.
    this.ruta.queryParamMap.subscribe((q) => {
      this.filtroOrigen = q.get('origen') ?? '';
      this.cargar(1);
    });

    this.service.getConfig().subscribe({
      next: (res) => (this.clientes = res.clientes),
      error: () => {},
    });

    this.searchSubject
      .pipe(debounceTime(400), distinctUntilChanged())
      .subscribe(() => this.cargar(1));
  }

  onSearchChange(): void {
    this.searchSubject.next(this.search);
  }

  cargar(page: number = this.currentPage): void {
    this.cargando = true;

    this.service.getAll({
      search: this.search,
      cliente: this.filtroCliente,
      estado: this.filtroEstado,
      desde: this.desde,
      hasta: this.hasta,
      origen: this.filtroOrigen,
    }, page, this.perPage).subscribe({
      next: (res) => {
        if (res.data.length === 0 && res.meta.current_page > 1) {
          this.cargar(res.meta.current_page - 1);
          return;
        }
        this.facturas    = res.data;
        this.totales     = res.totales;
        this.currentPage = res.meta.current_page;
        this.lastPage    = res.meta.last_page;
        this.total       = res.meta.total;
        this.cargando    = false;
      },
      error: () => {
        this.toastr.error('No se pudieron cargar las cuentas a cobrar', 'Error');
        this.cargando = false;
      },
    });
  }

  limpiarFiltros(): void {
    this.search = '';
    this.filtroCliente = null;
    this.filtroEstado = 'pendientes';
    this.desde = '';
    this.hasta = '';
    this.filtroOrigen = '';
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

  gestionar(f: CuentaPorCobrar): void {
    this.router.navigate(['/cuentas-por-cobrar', f.ven_id]);
  }
}