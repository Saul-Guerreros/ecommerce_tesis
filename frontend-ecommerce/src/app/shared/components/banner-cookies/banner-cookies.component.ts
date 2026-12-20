import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterModule } from '@angular/router';
import { ConsentimientoService } from '../../../core/services/consentimiento.service';

/**
 * Aviso de cookies. Aparece hasta que la persona decide, y de nuevo cuando
 * abre «Preferencias de cookies» desde el pie de página.
 * «Aceptar todo» y «Solo necesarias» tienen el mismo peso visual: rechazar
 * tiene que ser tan fácil como aceptar.
 */
@Component({
  selector: 'app-banner-cookies',
  standalone: true,
  imports: [FormsModule, RouterModule],
  templateUrl: './banner-cookies.component.html',
  styleUrl: './banner-cookies.component.css',
})
export class BannerCookiesComponent {
  readonly consentimiento = inject(ConsentimientoService);

  readonly visible = computed(() => !this.consentimiento.decidido() || this.consentimiento.panelAbierto());
  readonly configurando = signal(false);

  analitica = false;
  terceros = false;

  constructor() {
    // Al abrir las preferencias se muestran las opciones con la elección actual.
    effect(() => {
      if (this.consentimiento.panelAbierto()) {
        this.analitica = this.consentimiento.analitica();
        this.terceros = this.consentimiento.terceros();
        this.configurando.set(true);
      }
    }, { allowSignalWrites: true });
  }

  aceptarTodo(): void {
    this.consentimiento.aceptarTodo();
    this.configurando.set(false);
  }

  soloNecesarias(): void {
    this.consentimiento.soloNecesarias();
    this.configurando.set(false);
  }

  guardarSeleccion(): void {
    this.consentimiento.guardar(this.analitica, this.terceros);
    this.configurando.set(false);
  }

  cerrarPanel(): void {
    this.consentimiento.panelAbierto.set(false);
    this.configurando.set(false);
  }
}
