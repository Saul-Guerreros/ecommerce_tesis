import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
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

  constructor(
    private service: CuentasPorCobrarService,
    private router: Router,
    private toastr: ToastrService,
  ) {}

  ngOnInit(): void {
    this.cargar();

    this.service.getConfig().subscribe({
      next: (res) => (this.clientes = res.clientes),
      error: () => {},
    });

    this.searchSubject
      .pipe(debounceTime(400), distinctUntilChanged())
      .subscribe(() => this.cargar());
  }

  onSearchChange(): void {
    this.searchSubject.next(this.search);
  }

  cargar(): void {
    this.cargando = true;

    this.service.getAll({
      search: this.search,
      cliente: this.filtroCliente,
      estado: this.filtroEstado,
      desde: this.desde,
      hasta: this.hasta,
    }).subscribe({
      next: (res) => {
        this.facturas = res.data;
        this.totales = res.totales;
        this.cargando = false;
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
    this.cargar();
  }

  gestionar(f: CuentaPorCobrar): void {
    this.router.navigate(['/cuentas-por-cobrar', f.ven_id]);
  }
}