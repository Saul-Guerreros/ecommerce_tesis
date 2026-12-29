import { Component } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';

/** Ruta comodín (**): una URL que no existe ya no deja la página en blanco. */
@Component({
  selector: 'app-no-encontrado',
  standalone: true,
  imports: [FormsModule, RouterLink],
  templateUrl: './no-encontrado.component.html',
  styleUrl: './no-encontrado.component.css',
})
export class NoEncontradoComponent {
  busqueda = '';

  constructor(private router: Router) {}

  buscar(): void {
    const termino = this.busqueda.trim();
    this.router.navigate(['/productos-busqueda'], termino ? { queryParams: { search: termino } } : {});
  }
}
