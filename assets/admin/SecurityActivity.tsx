import { useEffect, useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy, securityActivityLabels } from './copy';

type AuditEvent = { type: keyof typeof securityActivityLabels; occurredAt: string };
const alertTypes = new Set<AuditEvent['type']>([
  'administrator.created', 'administrator.disabled', 'account.password_changed', 'account.session_revoked',
  'backup.site_restored',
  'extension.trusted_approved', 'extension.reviewed_approved',
]);
const seenKey = 'dusk-security-notifications-seen';

function eventKey(event: AuditEvent): string {
  return `${event.type}/${event.occurredAt}`;
}

function seenAlerts(): string[] {
  try {
    const saved: unknown = JSON.parse(localStorage.getItem(seenKey) ?? '[]');
    return Array.isArray(saved) && saved.length <= 20
      ? saved.filter((value): value is string => typeof value === 'string' && value.length <= 128) : [];
  } catch {
    return [];
  }
}

async function activity(signal?: AbortSignal): Promise<AuditEvent[] | null> {
  const response = await fetch('/admin/security/activity', { cache: 'no-store', signal });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return (await response.json() as { events: AuditEvent[] }).events;
}

const timeFormat = new Intl.DateTimeFormat(adminLanguage, { dateStyle: 'medium', timeStyle: 'medium' });

export function SecurityActivity() {
  const [events, setEvents] = useState<AuditEvent[] | null>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  const [opened, setOpened] = useState(false);
  const [notificationsUnavailable, setNotificationsUnavailable] = useState(false);
  const [acknowledged, setAcknowledged] = useState(seenAlerts);

  useEffect(() => {
    const controller = new AbortController();
    void activity(controller.signal).then((recent) => {
      if (!controller.signal.aborted) setEvents((current) => current === undefined ? recent : current);
    }).catch(() => {
      if (!controller.signal.aborted) setNotificationsUnavailable(true);
    });
    return () => controller.abort();
  }, []);

  const unseen = events?.filter((event) => alertTypes.has(event.type) && !acknowledged.includes(eventKey(event))) ?? [];

  function acknowledge() {
    const keys = [...new Set([...unseen.map(eventKey), ...acknowledged])].slice(0, 20);
    setAcknowledged(keys);
    try {
      localStorage.setItem(seenKey, JSON.stringify(keys));
    } catch {
      // The current tab still remembers the acknowledgement.
    }
  }

  async function load() {
    setBusy(true);
    setError(false);
    try {
      setEvents(await activity());
      setOpened(true);
      setNotificationsUnavailable(false);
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
      {unseen.length > 0 && <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line p-3">
        <p role="status">{copy.securityNotifications.replace('{count}', String(unseen.length))}</p>
        <button className="control" type="button" disabled={busy} onClick={acknowledge}>{copy.securityNotificationsRead}</button>
      </div>}
      {notificationsUnavailable && !error && <p role="alert">{copy.securityNotificationsUnavailable}</p>}
      {events !== null && <button className="control justify-self-start" type="button" disabled={busy}
        onClick={() => void load()}>{opened ? copy.securityActivityRefresh : copy.securityActivityOpen}</button>}
      {error && <p role="alert">{copy.securityActivityError}</p>}
      {events === null && <p>{copy.securityActivityOwnerOnly}</p>}
      {opened && events?.length === 0 && <p role="status">{copy.securityActivityEmpty}</p>}
      {opened && events && events.length > 0 && <>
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
