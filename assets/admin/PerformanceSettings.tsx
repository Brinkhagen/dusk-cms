import { useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';

type Options = { revision: number; renderCache: boolean; revalidation: boolean; timing: boolean };
type State = { options: Options; csrf: string };
type Sample = { duration: number; cache: 'hit' | 'miss' | 'off' };
const fields = ['renderCache', 'revalidation', 'timing'] as const;
const endpoint = '/admin/performance';

export function PerformanceSettings() {
  const [state, setState] = useState<State>();
  const [sample, setSample] = useState<Sample>();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<'saved' | 'error' | 'restricted' | 'conflict'>();
  const labels = { renderCache: copy.performanceCache, revalidation: copy.performanceRevalidate, timing: copy.performanceTiming };

  async function load() {
    const response = await fetch(endpoint, { cache: 'no-store' });
    if (response.status === 403) {
      setState(undefined);
      setMessage('restricted');
    } else if (response.ok) {
      setState(await response.json() as State);
    } else {
      throw new Error();
    }
  }

  async function perform(action: 'load' | 'save' | 'measure') {
    setBusy(true);
    setMessage(undefined);
    try {
      if (action === 'save' && state) {
        setSample(undefined);
        const response = await fetch(endpoint, {
          method: 'POST',
          cache: 'no-store',
          headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': state.csrf },
          body: JSON.stringify(state.options),
        });

        await load();
        if (response.status === 204) setMessage('saved');
        else if (response.status === 409) setMessage('conflict');
        else throw new Error();
      } else if (action === 'measure') {
        setSample(undefined);
        const response = await fetch('/', { cache: 'no-store', credentials: 'omit' });
        if (!response.ok) throw new Error();
        const timing = response.headers.get('Server-Timing')?.match(/^dusk;dur=(\d+\.\d+)$/);
        if (!timing) throw new Error();
        const value = response.headers.get('X-Dusk-Render-Cache');
        setSample({ duration: Number(timing[1]), cache: value === 'hit' || value === 'miss' ? value : 'off' });
      } else {
        await load();
      }
    } catch {
      setMessage('error');
    } finally {
      setBusy(false);
    }
  }

  const messages = {
    saved: copy.performanceSaved, error: copy.performanceError,
    conflict: copy.performanceConflict, restricted: copy.securityActivityOwnerOnly,
  };
  const cacheState = { hit: copy.performanceHit, miss: copy.performanceMiss, off: copy.performanceUncached };

  return (
    <section aria-labelledby="performance-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="performance-title" className="text-xl font-semibold">{copy.performanceTitle}</h2>
      {!state && message !== 'restricted' && <button className="control justify-self-start" type="button" disabled={busy}
        onClick={() => void perform('load')}>{copy.performanceOpen}</button>}
      {state && <>
        <p>{copy.performanceHelp}</p>
        <form className="grid gap-3" onSubmit={(event) => {
          event.preventDefault();
          void perform('save');
        }}>
          {fields.map((field) => <label key={field} className="flex items-start gap-2">
            <input type="checkbox" checked={state.options[field]} disabled={busy}
              onChange={(event) => {
                const checked = event.target.checked;
                setState({ ...state, options: { ...state.options, [field]: checked } });
              }} />
            {labels[field]}
          </label>)}
          <div className="flex flex-wrap gap-2">
            <button type="submit" className="control" disabled={busy}>{copy.performanceSave}</button>
            <button type="button" className="control" disabled={busy || !state.options.timing}
              onClick={() => void perform('measure')}>{copy.performanceMeasure}</button>
          </div>
        </form>
      </>}
      {message && <p role={message === 'error' || message === 'conflict' ? 'alert' : 'status'}>{messages[message]}</p>}
      {sample && <p role="status">{copy.performanceDuration.replace('{duration}',
        new Intl.NumberFormat(adminLanguage, { maximumFractionDigits: 2 }).format(sample.duration))} {cacheState[sample.cache]}</p>}
    </section>
  );
}
