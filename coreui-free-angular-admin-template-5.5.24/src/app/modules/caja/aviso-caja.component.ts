import { Component, Input, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule } from '@angular/router';
import { AlertModule } from '@coreui/angular';
import { AuthService } from '../../auth/services/auth.service';
import { CajaService } from './service/caja.service';

/**
 * Aviso para los modales de cobro: un cobro presencial (efectivo, cheque,
 * mostrador) necesita una caja abierta. Si no la hay, el backend lo
 * rechaza; el aviso lo anticipa y lleva a la pantalla Caja.
 *
 *   <app-aviso-caja [presencial]="esPresencial"></app-aviso-caja>
 */
@Component({
  selector: 'app-aviso-caja',
  standalone: true,
  imports: [CommonModule, RouterModule, AlertModule],
  template: `
    <c-alert color="warning" class="py-2 small" *ngIf="presencial && sinCaja">
      No tenés una caja abierta: este cobro presencial se va a rechazar.
      <a routerLink="/caja" class="alert-link">Abrir caja</a>
    </c-alert>
    <div class="small text-muted mb-2" *ngIf="presencial && caja">
      El cobro se registra en tu caja: {{ caja }}.
    </div>
  `,
})
export class AvisoCajaComponent implements OnInit {
  /** El host decide si el cobro pasa por la caja física. */
  @Input() presencial = true;

  sinCaja = false;
  caja: string | null = null;

  constructor(private service: CajaService, private auth: AuthService) {}

  ngOnInit(): void {
    // Sin permisos de caja no se consulta: el mensaje del backend alcanza.
    if (!this.auth.tienePermiso('caja.ver') && !this.auth.tienePermiso('caja.operar')) return;

    this.service.estado().subscribe({
      next: (e) => {
        this.sinCaja = !e.apertura;
        this.caja = e.apertura ? `${e.apertura.caja?.descripcion} · ${e.apertura.caja?.sucursal}` : null;
      },
      error: () => { /* el aviso es opcional: no se interrumpe el cobro */ },
    });
  }
}
