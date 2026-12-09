(() => {
  const key = 'dusk.public-appearance';
  const modes = new Set(['light', 'dark', 'system']);
  try {
    const saved = localStorage.getItem(key);
    if (modes.has(saved)) document.documentElement.dataset.publicAppearance = saved;
  } catch {
    // The configured site appearance is available without browser storage.
  }
  document.addEventListener('DOMContentLoaded', () => {
    const select = document.querySelector('[data-product-appearance]');
    if (!select) return;
    select.value = document.documentElement.dataset.publicAppearance ?? document.body.dataset.appearance ?? 'light';
    select.closest('[data-product-tools]').hidden = false;
    select.addEventListener('change', () => {
      if (!modes.has(select.value)) return;
      document.documentElement.dataset.publicAppearance = select.value;
      try {
        localStorage.setItem(key, select.value);
      } catch {
        // The visitor's selection still applies to the current document.
      }
    });
  });
})();
