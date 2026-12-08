import { useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy, securityActivityLabels } from './copy';

type AuditEvent = { type: keyof typeof securityActivityLabels; occurredAt: string };
const timeFormat = new Intl.DateTimeFormat(adminLanguage, { dateStyle: 'medium', timeStyle: 'medium' });

export function SecurityActivity() {
  const [events, setEvents] = useState<AuditEvent[] | null>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);

  async function load() {
    setBusy(true);
    setError(false);
    try {
      const response = await fetch('/admin/security/activity', { cache: 'no-store' });
      if (response.status === 403) {
        setEvents(null);
        return;
      }
      if (!response.ok) throw new Error();
      const result = await response.json() as { events: AuditEvent[] };
      setEvents(result.events);
    } catch {
      setEvents(undefined);
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="security-activity-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="security-activity-title" className="text-xl font-semibold">{copy.securityActivity}</h2>
      {events !== null && <button className="control justify-self-start" type="button" disabled={busy}
        onClick={() => void load()}>{events ? copy.securityActivityRefresh : copy.securityActivityOpen}</button>}
      {error && <p role="alert">{copy.securityActivityError}</p>}
      {events === null && <p>{copy.securityActivityOwnerOnly}</p>}
      {events?.length === 0 && <p role="status">{copy.securityActivityEmpty}</p>}
      {events && events.length > 0 && <>
        <p className="sr-only" role="status">
          {copy.securityActivityLoaded.replace('{count}', String(events.length))}
        </p>
        <ol className="divide-y divide-line">
          {events.map(({ type, occurredAt }, index) => (
            <li className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3"
              key={`${type}/${occurredAt}/${index}`}>
              <span>{securityActivityLabels[type]}</span>
              <time className="text-sm text-muted" dateTime={occurredAt}>{timeFormat.format(new Date(occurredAt))}</time>
            </li>
          ))}
        </ol>
      </>}
    </section>
  );
}
