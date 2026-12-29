import { NavigationError, Router } from '@angular/router';

/**
 * Cada página de la tienda se descarga aparte (loadComponent) y el nombre de
 * su archivo cambia en cada build (chunk-XXXX.js). Si alguien tiene la
 * pestaña abierta desde antes de un despliegue, al navegar pide un chunk que
 * ya no existe: el servidor responde 404 y Angular cancela la navegación sin
 * avisar, así que el enlace "no hace nada".
 *
 * Solución: ante ese error puntual se carga la URL de destino desde cero, lo
 * que trae el index.html y los chunks nuevos. Para no entrar en un bucle si
 * el problema fuera otro (servidor caído, sin conexión), la misma URL se
 * recarga como mucho una vez cada 10 segundos.
 */
const CLAVE = 'zi_recarga_por_chunk';
const ESPERA_MS = 10_000;

const ERROR_DE_CHUNK =
  /Failed to fetch dynamically imported module|error loading dynamically imported module|Importing a module script failed|ChunkLoadError|Loading chunk [\w-]+ failed/i;

export function esErrorDeChunk(error: unknown): boolean {
  const texto = error instanceof Error ? `${error.name} ${error.message}` : String(error ?? '');
  return ERROR_DE_CHUNK.test(texto);
}

/** Se suscribe a los errores de navegación. Devuelve la función para cancelar. */
export function recuperarChunkFaltante(router: Router): () => void {
  const sub = router.events.subscribe((evento) => {
    if (!(evento instanceof NavigationError) || !esErrorDeChunk(evento.error)) {
      return;
    }

    try {
      const previo = JSON.parse(sessionStorage.getItem(CLAVE) ?? 'null') as { url: string; t: number } | null;
      if (previo?.url === evento.url && Date.now() - previo.t < ESPERA_MS) {
        return; // esta misma URL ya se recargó recién: no insistir
      }
      sessionStorage.setItem(CLAVE, JSON.stringify({ url: evento.url, t: Date.now() }));
    } catch {
      // sessionStorage bloqueado: se recarga igual (el caso es excepcional)
    }

    window.location.assign(evento.url);
  });

  return () => sub.unsubscribe();
}
