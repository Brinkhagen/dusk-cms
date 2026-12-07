import { useState } from 'react';
import { copy } from './copy';

type State = { enabled: boolean; revision: number; fingerprint: string; requiresApproval: boolean; csrf: string };
const endpoint = '/admin/extensions/trusted-reference';

async function readState(): Promise<State | null> {
  const response = await fetch(endpoint, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return await response.json() as State;
}

export function TrustedReferenceSettings() {
  const [state, setState] = useState<State | null>();
  const [confirmed, setConfirmed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  const [status, setStatus] = useState('');

  async function load() {
    setBusy(true);
    setError(false);
    try {
      setState(await readState());
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  async function change(approve: boolean) {
    if (!state || (approve && !confirmed)) return;
    setBusy(true);
    setError(false);
    setStatus('');
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': state.csrf },
        cache: 'no-store',
        body: JSON.stringify({
          revision: state.revision,
          approval: approve ? state.fingerprint : null,
          acknowledged: approve,
        }),
      });
      setState(await readState());
      setConfirmed(false);
      if (response.status === 409) {
        setStatus(copy.extensionChanged);
      } else if (response.ok) {
        setStatus(copy.extensionSaved);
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
    <section aria-labelledby="trusted-extensions-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="trusted-extensions-title" className="text-xl font-semibold">{copy.trustedPhpTitle}</h2>
      <p>{copy.trustedPhpRisk}</p>
      {error && <p role="alert">{copy.extensionError}</p>}
      <p role="status">{status}</p>
      {state === undefined && <button className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.trustedPhpInspect}</button>}
      {state === null && <p>{copy.extensionsRestricted}</p>}
      {state && <>
        <p className="wrap-anywhere">{copy.trustedPhpFingerprint} {state.fingerprint}</p>
        {state.requiresApproval && <p>{copy.trustedPhpChanged}</p>}
        {!state.enabled && <label className="flex items-start gap-2">
          <input type="checkbox" checked={confirmed} disabled={busy}
            onChange={(event) => setConfirmed(event.target.checked)} />
          <span>{copy.trustedPhpAcknowledge}</span>
        </label>}
        <button className="control justify-self-start" disabled={busy || (!state.enabled && !confirmed)}
          onClick={() => void change(!state.enabled)}>
          {state.enabled ? copy.trustedPhpDisable : copy.trustedPhpApprove}
        </button>
      </>}
    </section>
  );
}
