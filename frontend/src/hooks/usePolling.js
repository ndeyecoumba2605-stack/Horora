import { useEffect, useRef } from 'react';

/**
 * Appelle `callback` toutes les `delay` millisecondes, uniquement quand
 * l'onglet est visible (document.visibilityState). Quand l'onglet redevient
 * visible, un appel est fait tout de suite puis le minuteur reprend.
 * Le premier chargement reste à la charge de la page.
 */
export function usePolling(callback, delay = 5000, enabled = true) {
  const saved = useRef(callback);

  useEffect(() => {
    saved.current = callback;
  });

  useEffect(() => {
    if (!enabled) return undefined;
    let timer = null;

    const tick = () => {
      if (document.visibilityState === 'visible') saved.current();
    };
    const start = () => {
      if (!timer) timer = window.setInterval(tick, delay);
    };
    const stop = () => {
      window.clearInterval(timer);
      timer = null;
    };
    const onVisibility = () => {
      if (document.visibilityState === 'visible') {
        saved.current();
        start();
      } else {
        stop();
      }
    };

    if (document.visibilityState === 'visible') start();
    document.addEventListener('visibilitychange', onVisibility);
    return () => {
      stop();
      document.removeEventListener('visibilitychange', onVisibility);
    };
  }, [delay, enabled]);
}