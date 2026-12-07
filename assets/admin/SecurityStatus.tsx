import { useState } from 'react';
import { copy, securityStatusLabels } from './copy';

type Checks = Record<keyof typeof securityStatusLabels, boolean>;
type Integrity = {
  state: 'verified' | 'changed' | 'unavailable';
  checked: number;
  mismatches: number;
  paths: string[];
  unexpectedPublic: number;
};

export function SecurityStatus() {
  const [checks, setChecks] = useState<Checks | null>();
  const [integrity, setIntegrity] = useState<Integrity>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function run(check: 'status' | 'integrity') {
    setBusy(true);
    setError('');
    if (check === 'integrity') setIntegrity(undefined);
    try {
      const response = await fetch(`/admin/security/${check}`, { cache: 'no-store' });
      if (response.status === 403) {
        setChecks(null);
        setIntegrity(undefined);
      } else if (response.ok && check === 'status') {
        setChecks((await response.json() as { checks: Checks }).checks);
      } else if (response.ok) {
        setIntegrity(await response.json() as Integrity);
      } else {
        setError(response.status === 429 ? copy.securityScanLimited : copy.securityCheckError);
      }
    } catch {
      setError(copy.securityCheckError);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="security-status-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="security-status-title" className="text-xl font-semibold">{copy.securityStatus}</h2>
      {checks === null ? <p>{copy.securityActivityOwnerOnly}</p> : <>
        <div className="flex flex-wrap gap-2">
          <button type="button" className="control" disabled={busy} onClick={() => void run('status')}>
            {copy.securityCheckRun}
          </button>
          <button type="button" className="control" disabled={busy} onClick={() => void run('integrity')}>
            {copy.securityScanRun}
          </button>
        </div>
        {error && <p role="alert">{error}</p>}
        {checks && <ul className="divide-y divide-line">
          {(Object.keys(securityStatusLabels) as Array<keyof Checks>).map((key) => (
            <li className="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3" key={key}>
              <span>{securityStatusLabels[key]}</span>
              <span>{checks[key] ? copy.securityCheckPassed : copy.securityCheckAttention}</span>
            </li>
          ))}
        </ul>}
        {integrity && <section aria-label={copy.securityScanTitle}>
          <p role="status">{copy.securityIntegrityStates[integrity.state]}</p>
          {integrity.state !== 'unavailable' && <p>
            {copy.securityScanSummary.replace('{total}', String(integrity.checked))
              .replace('{changed}', String(integrity.mismatches))
              .replace('{unexpected}', String(integrity.unexpectedPublic))}
          </p>}
          {integrity.paths.length > 0 && <ul className="mt-2 list-disc ps-5">
            {integrity.paths.map((path) => <li className="wrap-anywhere" key={path}>{path}</li>)}
          </ul>}
        </section>}
      </>}
    </section>
  );
}
