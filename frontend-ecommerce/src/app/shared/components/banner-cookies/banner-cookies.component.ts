import { Component, NgZone, afterNextRender, computed, effect, inject, signal } from '@angular/core';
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

  /**
   * El aviso se muestra recién cuando la página ya pintó y la fuente cargó.
   * Si aparece antes, el cambio de fuente lo reacomoda y la caja "salta"
   * (Lighthouse medía CLS 0,71 solo por este aviso). Un elemento fijo que
   * aparece no cuenta como salto; uno que se mueve, sí.
   */
  private readonly listo = signal(false);

  readonly visible = computed(
    () => this.listo() && (!this.consentimiento.decidido() || this.consentimiento.panelAbierto())
  );
  readonly configurando = signal(false);

  analitica = false;
  terceros = false;

  constructor() {
    // afterNextRender corre FUERA de la zona de Angular: un signal cambiado
    // ahí no repinta la vista en Angular 17, y el aviso quedaba oculto hasta
    // que otra cosa (una respuesta HTTP, un clic) disparara el repintado.
    // Por eso el cambio se hace con zone.run().
    const zone = inject(NgZone);
    afterNextRender(() => {
      const fuentes = (document as Document & { fonts?: FontFaceSet }).fonts;
      const mostrar = () => setTimeout(() => zone.run(() => this.listo.set(true)), 300);
      fuentes?.ready ? fuentes.ready.then(mostrar, mostrar) : mostrar();
    });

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
