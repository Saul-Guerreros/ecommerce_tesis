/**
 * UIkit genera los puntos de navegación de sliders y slideshows
 * (<ul class="uk-dotnav"><li><a href="#"></a></li>) sin texto: un lector de
 * pantalla solo anuncia "enlace". Esta función les pone aria-label
 * ("Ir a la diapositiva 2 de 5") apenas aparecen en el DOM.
 *
 * Usa un MutationObserver con un solo recorrido por cuadro (rAF), así el
 * costo es mínimo aunque UIkit regenere los puntos al cambiar el ancho.
 * Devuelve la función para desconectarlo.
 */
export function etiquetarPuntosSlider(raiz: HTMLElement = document.body): () => void {
  let pendiente = false;

  const etiquetar = () => {
    pendiente = false;
    raiz.querySelectorAll<HTMLUListElement>('.uk-dotnav').forEach((lista) => {
      const enlaces = Array.from(lista.querySelectorAll<HTMLAnchorElement>(':scope > li > a'));
      enlaces.forEach((a, i) => {
        const etiqueta = `Ir a la diapositiva ${i + 1} de ${enlaces.length}`;
        if (a.getAttribute('aria-label') !== etiqueta) {
          a.setAttribute('aria-label', etiqueta);
        }
      });
    });
  };

  const observador = new MutationObserver(() => {
    if (!pendiente) {
      pendiente = true;
      requestAnimationFrame(etiquetar);
    }
  });

  observador.observe(raiz, { childList: true, subtree: true });
  etiquetar();
  return () => observador.disconnect();
}
