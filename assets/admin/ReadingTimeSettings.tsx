import { useState } from 'react';
import { copy } from './copy';

type State = { enabled: boolean; revision: number; csrf: string };
const endpoint = '/admin/extensions/reading-time';

async function readState(): Promise<State | null> {
  const response = await fetch(endpoint, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return await response.json() as State;
}

export function ReadingTimeSettings() {
  const [state, setState] = useState<State | null>();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState(false);

  async function load() {
    setBusy(true);
    setError(false);
    setMessage('');
    try {
      setState(await readState());
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  async function toggle(current: State) {
    setBusy(true);
    setError(false);
    setMessage('');
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': current.csrf },
        cache: 'no-store',
        body: JSON.stringify({ enabled: !current.enabled, revision: current.revision }),
      });
      setState(await readState());
      if (response.status === 409) {
        setMessage(copy.extensionChanged);
      } else if (response.ok) {
        setMessage(copy.extensionSaved);
      } else {
        setError(true);
      }
    } catch {
      setState(undefined);
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="extensions-title" aria-busy={busy} className="mt-6 grid max-w-2xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="extensions-title" className="text-xl font-semibold">{copy.extensions}</h2>
      {error && <p role="alert">{copy.extensionError}</p>}
      <p role="status">{message}</p>
      {state === undefined && <button className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.manageExtensions}</button>}
      {state === null && <p>{copy.extensionsRestricted}</p>}
      {state && <div className="grid gap-3">
        <h3 className="font-semibold">{copy.readingTime}</h3>
        <p>{copy.readingTimeDescription}</p>
        <button className="control justify-self-start" disabled={busy} onClick={() => void toggle(state)}>
          {state.enabled ? copy.disableReadingTime : copy.enableReadingTime}
        </button>
      </div>}
    </section>
  );
}
