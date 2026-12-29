import { Component, DestroyRef, afterNextRender, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router, RouterOutlet } from '@angular/router';
import { HeaderComponent } from './shared/header/header.component';
import { FooterComponent } from './shared/footer/footer.component';
import { ChatWidgetComponent } from './shared/components/Chat/chat-widget.component';
import { ComparadorBandejaComponent } from './shared/components/comparador-bandeja/comparador-bandeja.component';
import { BannerCookiesComponent } from './shared/components/banner-cookies/banner-cookies.component';
import { etiquetarPuntosSlider } from './core/a11y/etiquetar-puntos-slider';
import { recuperarChunkFaltante } from './core/navegacion/recuperar-chunk-faltante';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, RouterOutlet, HeaderComponent, FooterComponent, ChatWidgetComponent, ComparadorBandejaComponent, BannerCookiesComponent],
  templateUrl: './app.component.html',
  styleUrl: './app.component.css'
})
export class AppComponent {
  title = 'ecommerce';

  constructor() {
    const destroyRef = inject(DestroyRef);
    const router = inject(Router);
    // Solo en el navegador (afterNextRender no corre en SSR).
    afterNextRender(() => {
      destroyRef.onDestroy(etiquetarPuntosSlider());
      destroyRef.onDestroy(recuperarChunkFaltante(router));
    });
  }
}
