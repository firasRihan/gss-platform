(() => {
  if (window.parent !== window && new URLSearchParams(location.search).get('gss-edit') === '1') return;
  const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
  if (motion.matches || !CSS.supports('mask-composite', 'exclude')) return;

  const visitKey = 'gss-home-intro-seen';
  try {
    if (sessionStorage.getItem(visitKey)) return;
    sessionStorage.setItem(visitKey, '1');
  } catch {
    return;
  }

  const root = document.documentElement;
  const listeners = new AbortController();
  const { signal } = listeners;
  root.classList.add('home-intro-playing');

  const deadline = window.setTimeout(finish, 1700);

  function finish() {
    root.classList.remove('home-intro-playing');
    window.clearTimeout(deadline);
    listeners.abort();
  }

  document.addEventListener('animationend', event => {
    if (event.animationName === 'home-intro-reveal') finish();
  }, { signal });
  window.addEventListener('keydown', finish, { signal, capture: true });
  window.addEventListener('pointerdown', finish, { signal, capture: true });
  window.addEventListener('wheel', finish, { signal, passive: true });
  window.addEventListener('pagehide', finish, { signal });
  motion.addEventListener('change', finish, { signal });
})();
