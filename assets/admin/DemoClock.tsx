import { useEffect, useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';

export function DemoClock({ expires, idleSeconds, onActivity }: {
  expires: number;
  idleSeconds?: number;
  onActivity: (deadline: number) => void;
}) {
  const [time, setTime] = useState(Date.now);
  useEffect(() => {
    const timer = window.setInterval(() => setTime(Date.now()), 15_000);
    return () => window.clearInterval(timer);
  }, []);

  useEffect(() => {
    if (!idleSeconds) return;
    const interval = Math.min(60_000, idleSeconds * 250);
    let last = 0;
    const source = new AbortController();
    const events = ['pointerdown', 'keydown', 'input', 'wheel'] as const;
    function record(event: Event) {
      const now = Date.now();
      if (!event.isTrusted || document.visibilityState !== 'visible' ||
          now - last < interval) return;
      last = now;
      void fetch('/demo/activity', { method: 'POST', cache: 'no-store', signal: source.signal })
        .then(response => {
          const deadline = response.headers.get('X-Dusk-Demo-Expires');
          if (response.ok && deadline && /^\d{1,10}$/.test(deadline)) onActivity(Number(deadline));
        })
        .catch(() => undefined);
    }
    for (const event of events) document.addEventListener(event, record, { passive: true });
    return () => {
      source.abort();
      for (const event of events) document.removeEventListener(event, record);
    };
  }, [idleSeconds, onActivity]);

  const minutes = Math.max(0, Math.ceil((expires * 1000 - time) / 60_000));
  const integer = new Intl.NumberFormat(adminLanguage, { minimumIntegerDigits: 2 });
  const duration = `${integer.format(Math.floor(minutes / 60))}:${integer.format(minutes % 60)}`;
  return <p className="rounded-md border border-line bg-raised px-2 py-1 text-xs tabular-nums text-muted">
    {minutes ? <>{copy.demoTime} <strong className="text-ink">{duration}</strong></> : copy.demoEnded}
    {minutes > 0 && minutes <= 5 && <span className="ms-2 font-semibold" role="status">{copy.demoExpiryWarning}</span>}
  </p>;
}
