import { useEffect, useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';

export function DemoClock({ expires }: { expires: number }) {
  const [time, setTime] = useState(Date.now);
  useEffect(() => {
    const timer = window.setInterval(() => setTime(Date.now()), 15_000);
    return () => window.clearInterval(timer);
  }, []);

  const minutes = Math.max(0, Math.ceil((expires * 1000 - time) / 60_000));
  const integer = new Intl.NumberFormat(adminLanguage, { minimumIntegerDigits: 2 });
  const duration = `${integer.format(Math.floor(minutes / 60))}:${integer.format(minutes % 60)}`;
  return <p className="rounded-md border border-line bg-raised px-2 py-1 text-xs tabular-nums text-muted">
    {minutes ? <>{copy.demoTime} <strong className="text-ink">{duration}</strong></> : copy.demoEnded}
  </p>;
}
