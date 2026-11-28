import { NgModule } from '@angular/core';
import { CommonModule } from '@angular/common';

import { CuentasPorCobrarRoutingModule } from './cuentas-por-cobrar-routing.module';
import { CuentasPorCobrarComponent } from './cuentas-por-cobrar.component';
import { ListCuentasPorCobrarComponent } from './list-cuentas-por-cobrar/list-cuentas-por-cobrar.component';
import { DetalleCuentaCobrarComponent } from './detalle-cuenta-cobrar/detalle-cuenta-cobrar.component';

/**
 * Los componentes son standalone: entran por imports, no por declarations.
 * Los modales no se listan acá porque los importa el detalle, que es quien
 * los usa.
 */
@NgModule({
  declarations: [],
  imports: [
    CommonModule,
    CuentasPorCobrarRoutingModule,
    CuentasPorCobrarComponent,
    ListCuentasPorCobrarComponent,
    DetalleCuentaCobrarComponent,
  ],
})
export class CuentasPorCobrarModule {}