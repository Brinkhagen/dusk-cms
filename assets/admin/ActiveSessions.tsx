import { useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';

type Session = { id: string; started: number; expires: number };
type Registry = { sessions: Session[]; current: string; csrf: string };

export function ActiveSessions() {
  const [registry, setRegistry] = useState<Registry>();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<'done' | 'error'>();
  const date = new Intl.DateTimeFormat(adminLanguage, { dateStyle: 'medium', timeStyle: 'medium' });
  const endpoint = '/admin/account/sessions';

  async function refresh(id?: string) {
    setBusy(true);
    setMessage(undefined);
    try {
      if (id && registry) {
        const response = await fetch(endpoint, {
          method: 'POST',
          cache: 'no-store',
          headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': registry.csrf },
          body: JSON.stringify({ id }),
        });
        if (response.status !== 204) throw new Error();
        setMessage('done');
      }
      const result = await fetch(endpoint, { cache: 'no-store' });
      if (!result.ok) throw new Error();
      setRegistry(await result.json() as Registry);
    } catch {
      setRegistry(undefined);
      setMessage('error');
    } finally {
      setBusy(false);
    }
  }

  return (
    <details className="mt-6 max-w-2xl rounded-xl border border-line bg-surface p-6" onToggle={(event) => {
      if (event.currentTarget.open && !busy) void refresh();
    }}>
      <summary className="cursor-pointer font-semibold">{copy.activeSessions}</summary>
      <p className="mt-3 text-sm text-muted">{copy.sessionLimit}</p>
      {message === 'done' && <p role="status">{copy.sessionEnded}</p>}
      {message === 'error' && <p role="alert">{copy.sessionRequestFailed}</p>}
      <button className="control my-3" type="button" disabled={busy} onClick={() => void refresh()}>
        {copy.refreshSessions}
      </button>
      {registry && (
        <ul className="grid gap-3">
          {registry.sessions.map((session) => (
            <li key={session.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-2">
              <div>
                <p>{copy.sessionStarted} <time dateTime={new Date(session.started * 1000).toISOString()}>
                  {date.format(session.started * 1000)}
                </time></p>
                <p className="text-sm text-muted">{copy.sessionExpires} <time dateTime={new Date(session.expires * 1000).toISOString()}>
                  {date.format(session.expires * 1000)}
                </time></p>
              </div>
              {registry.current === session.id
                ? <span className="font-semibold">{copy.currentSession}</span>
                : <button className="control" type="button" disabled={busy}
                  aria-label={`${copy.endSession} (${date.format(session.started * 1000)})`}
                  onClick={() => void refresh(session.id)}>{copy.endSession}</button>}
            </li>
          ))}
        </ul>
      )}
    </details>
  );
}
