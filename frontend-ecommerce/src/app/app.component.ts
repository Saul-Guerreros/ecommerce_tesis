import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterOutlet } from '@angular/router';
import { HeaderComponent } from './shared/header/header.component';
import { FooterComponent } from './shared/footer/footer.component';
import { ChatWidgetComponent } from './shared/components/Chat/chat-widget.component';
import { ComparadorBandejaComponent } from './shared/components/comparador-bandeja/comparador-bandeja.component';
import { BannerCookiesComponent } from './shared/components/banner-cookies/banner-cookies.component';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, RouterOutlet, HeaderComponent, FooterComponent, ChatWidgetComponent, ComparadorBandejaComponent, BannerCookiesComponent],
  templateUrl: './app.component.html',
  styleUrl: './app.component.css'
})
export class AppComponent {
  title = 'ecommerce';
}
