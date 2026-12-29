import { DOCUMENT } from '@angular/common';
import { Injectable, inject } from '@angular/core';
import { Meta, Title } from '@angular/platform-browser';
import { ActivatedRouteSnapshot, RouterStateSnapshot, TitleStrategy } from '@angular/router';

export interface DatosSeo {
  /** Título sin el nombre del sitio (se agrega solo). */
  titulo?: string | null;
  descripcion?: string | null;
  /** URL absoluta de la imagen para compartir (WhatsApp, Facebook). */
  imagen?: string | null;
  tipo?: 'website' | 'product';
  /** Páginas privadas o sin contenido propio: que el buscador no las indexe. */
  noindex?: boolean;
}

const SITIO = 'Z Informática';
const DESCRIPCION_DEFECTO =
  'Notebooks, componentes, periféricos y servicio técnico. Comprá online en Z Informática.';
const ID_JSON_LD = 'seo-json-ld';

/**
 * Título, descripción, Open Graph, canonical y robots de cada página.
 *
 * SeoTitleStrategy lo llama en cada navegación con los datos de la ruta
 * (`title` y `data.descripcion` / `data.noindex`). Las páginas con contenido
 * dinámico (ficha de producto, búsqueda) lo vuelven a llamar al tener los datos.
 */
@Injectable({ providedIn: 'root' })
export class SeoService {
  private readonly title = inject(Title);
  private readonly meta = inject(Meta);
  private readonly document = inject(DOCUMENT);

  actualizar(datos: DatosSeo): void {
    const titulo = this.tituloCompleto(datos.titulo);
    const descripcion = this.recortar(datos.descripcion || DESCRIPCION_DEFECTO, 160);
    const url = this.urlCanonica();

    this.title.setTitle(titulo);
    this.etiqueta('name', 'description', descripcion);
    this.etiqueta('name', 'robots', datos.noindex ? 'noindex, nofollow' : 'index, follow');

    this.etiqueta('property', 'og:site_name', SITIO);
    this.etiqueta('property', 'og:locale', 'es_PY');
    this.etiqueta('property', 'og:type', datos.tipo ?? 'website');
    this.etiqueta('property', 'og:title', titulo);
    this.etiqueta('property', 'og:description', descripcion);
    this.etiqueta('property', 'og:url', url);
    this.etiqueta('name', 'twitter:card', datos.imagen ? 'summary_large_image' : 'summary');

    if (datos.imagen) {
      this.etiqueta('property', 'og:image', this.absoluta(datos.imagen));
    } else {
      this.meta.removeTag('property="og:image"');
    }

    this.canonical(url);
  }

  /** Datos estructurados (schema.org) de la página actual. */
  jsonLd(datos: Record<string, unknown> | null): void {
    this.document.getElementById(ID_JSON_LD)?.remove();
    if (!datos) return;

    const script = this.document.createElement('script');
    script.id = ID_JSON_LD;
    script.type = 'application/ld+json';
    script.text = JSON.stringify(datos);
    this.document.head.appendChild(script);
  }

  absoluta(url: string): string {
    return new URL(url, this.document.location.origin).toString();
  }

  private tituloCompleto(titulo?: string | null): string {
    if (!titulo) return `${SITIO} | Tecnología, componentes y servicio técnico`;
    return titulo.includes(SITIO) ? titulo : `${titulo} | ${SITIO}`;
  }

  /** Sin query string: la búsqueda y sus filtros no son páginas distintas. */
  private urlCanonica(): string {
    const { origin, pathname } = this.document.location;
    return origin + pathname;
  }

  private canonical(url: string): void {
    let link = this.document.head.querySelector<HTMLLinkElement>('link[rel="canonical"]');
    if (!link) {
      link = this.document.createElement('link');
      link.rel = 'canonical';
      this.document.head.appendChild(link);
    }
    link.href = url;
  }

  private etiqueta(atributo: 'name' | 'property', clave: string, contenido: string): void {
    this.meta.updateTag({ [atributo]: clave, content: contenido }, `${atributo}="${clave}"`);
  }

  private recortar(texto: string, max: number): string {
    const limpio = texto.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    return limpio.length <= max ? limpio : limpio.slice(0, max - 1).trimEnd() + '…';
  }
}

/**
 * Reemplaza la TitleStrategy por defecto: además del <title>, actualiza la
 * descripción, Open Graph, canonical y robots con los datos de la ruta.
 */
@Injectable({ providedIn: 'root' })
export class SeoTitleStrategy extends TitleStrategy {
  private readonly seo = inject(SeoService);

  override updateTitle(estado: RouterStateSnapshot): void {
    let ruta: ActivatedRouteSnapshot = estado.root;
    let noindex = false;
    let descripcion: string | undefined;

    // Recorre hasta la ruta hija activa: `noindex` en un padre (checkout,
    // perfil) alcanza a todos sus pasos.
    while (ruta) {
      noindex = noindex || !!ruta.data?.['noindex'];
      descripcion = ruta.data?.['descripcion'] ?? descripcion;
      if (!ruta.firstChild) break;
      ruta = ruta.firstChild;
    }

    this.seo.jsonLd(null);
    this.seo.actualizar({ titulo: this.buildTitle(estado), descripcion, noindex });
  }
}
