import { Injectable, PLATFORM_ID, computed, inject, signal } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';

/**
 * Consentimiento de cookies y almacenamiento local (modelo opt-in).
 *
 * Categorías:
 *  - necesarias: sesión, carrito, favoritos, comparador. Siempre activas.
 *  - analitica:  identificador anónimo del visitante (zi_visitante), registro de
 *                búsquedas/vistas y recomendaciones personalizadas con IA.
 *  - terceros:   contenido de otros sitios que deja sus cookies (Google Maps).
 *
 * Hasta que la persona decide, solo funciona lo necesario.
 * Subir VERSION vuelve a pedir el consentimiento (p. ej. si se agrega una categoría).
 */
export interface Consentimiento {
  version: number;
  analitica: boolean;
  terceros: boolean;
  fecha: string;
}

const CLAVE = 'zi_consentimiento';
const VERSION = 1;
/** Identificador del visitante (ActividadTiendaService): se borra si no hay consentimiento. */
export const CLAVE_VISITANTE = 'zi_visitante';

@Injectable({ providedIn: 'root' })
export class ConsentimientoService {
  private readonly esNavegador = isPlatformBrowser(inject(PLATFORM_ID));
  private readonly estado = signal<Consentimiento | null>(this.leer());

  /** Panel de preferencias abierto desde el pie de página. */
  readonly panelAbierto = signal(false);

  readonly decidido = computed(() => this.estado() !== null);
  readonly analitica = computed(() => this.estado()?.analitica === true);
  readonly terceros = computed(() => this.estado()?.terceros === true);

  aceptarTodo(): void {
    this.guardar(true, true);
  }

  soloNecesarias(): void {
    this.guardar(false, false);
  }

  guardar(analitica: boolean, terceros: boolean): void {
    const valor: Consentimiento = { version: VERSION, analitica, terceros, fecha: new Date().toISOString() };
    this.estado.set(valor);
    this.panelAbierto.set(false);
    if (!this.esNavegador) return;

    try {
      localStorage.setItem(CLAVE, JSON.stringify(valor));
      if (!analitica) localStorage.removeItem(CLAVE_VISITANTE); // retirar el consentimiento borra el id
    } catch {
      // sin localStorage (modo privado estricto): la elección vale solo para esta visita
    }
  }

  abrirPreferencias(): void {
    this.panelAbierto.set(true);
  }

  private leer(): Consentimiento | null {
    if (!this.esNavegador) return null;
    try {
      const valor = JSON.parse(localStorage.getItem(CLAVE) ?? 'null') as Consentimiento | null;
      return valor?.version === VERSION ? valor : null;
    } catch {
      return null;
    }
  }
}
