(() => {
  const appearanceKey = 'dusk.demo.appearance';
  const modes = ['system', 'light', 'dark'];
  let appearance = 'light';
  try {
    const saved = localStorage.getItem(appearanceKey);
    if (modes.includes(saved)) appearance = saved;
  } catch {
    // The browser's system appearance remains available without storage.
  }
  document.documentElement.dataset.appearance = appearance;

  document.addEventListener('DOMContentLoaded', () => {
    let handoffPending = false;
    for (const link of document.querySelectorAll('[data-handoff]')) {
      link.addEventListener('click', async event => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || Date.now() >= Number(link.dataset.grantEnd) * 1000) return;
        const form = document.getElementById('handoff-' + link.dataset.handoff);
        if (!form) return;
        event.preventDefault();
        if (handoffPending) return;
        handoffPending = true;
        link.setAttribute('aria-busy', 'true');
        try {
          const response = await fetch('/authorize', {
            method: 'POST',
            cache: 'no-store',
            body: new URLSearchParams({ instance: form.dataset.instance, reference: form.dataset.reference }),
          });
          if (response.ok) {
            const transfer = await response.text();
            if (/^[A-Za-z0-9_-]{43}$/.test(transfer)) {
              form.elements.namedItem('grant').value = transfer;
              form.requestSubmit();
              return;
            }
          }
        } catch {
          // Keep the normal website and login accessible.
        }
        location.assign(link.href);
      });
    }
    for (const form of document.querySelectorAll('form[data-provision]')) {
      form.addEventListener('submit', event => {
        const main = form.closest('main');
        if (main.getAttribute('aria-busy') === 'true') {
          event.preventDefault();
          return;
        }
        main.setAttribute('aria-busy', 'true');
        main.querySelectorAll('[data-provision] button').forEach(button => { button.disabled = true; });
        main.querySelector('.provision-status').textContent = form.dataset.provision;
      });
    }

    const picker = document.querySelector('#portal-appearance');
    if (picker) {
      picker.value = appearance;
      picker.closest('.appearance').hidden = false;
      picker.addEventListener('change', () => {
        if (!modes.includes(picker.value)) return;
        document.documentElement.dataset.appearance = picker.value;
        try {
          localStorage.setItem(appearanceKey, picker.value);
        } catch {
          // The selected mode still takes effect on the current page.
        }
      });
    }

    const deadline = document.querySelector('[data-deadline]');
    if (deadline) {
      const expires = Number(deadline.dataset.deadline) * 1000;
      const expiry = deadline.parentElement.querySelector('time');
      const warning = deadline.parentElement.querySelector('[data-expiry-warning]');
      expiry.textContent = new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium', timeStyle: 'short',
      }).format(expires);
      const update = () => {
        const remaining = Math.max(0, Math.ceil((expires - Date.now()) / 1000));
        deadline.textContent = [Math.floor(remaining / 3600), Math.floor(remaining / 60) % 60, remaining % 60]
          .map(value => String(value).padStart(2, '0')).join(':');
        if (remaining <= 300) {
          const message = remaining === 0 ? deadline.dataset.expired : deadline.dataset.warning;
          if (warning.textContent !== message) {
            warning.hidden = false;
            warning.textContent = message;
          }
        }
      };
      update();
      window.setInterval(update, 1000);
    }

    for (const copy of document.querySelectorAll('.copy-credentials')) {
      if (!navigator.clipboard) continue;
      copy.hidden = false;
      copy.addEventListener('click', async () => {
        const panel = copy.closest('.credentials');
        const status = panel.querySelector('.copy-status');
        const credential = copy.closest('dd').querySelector('code').textContent;
        try {
          await navigator.clipboard.writeText(credential);
          status.textContent = copy.dataset.copied;
        } catch {
          status.textContent = copy.dataset.failed;
        }
      });
    }
  });
})();
