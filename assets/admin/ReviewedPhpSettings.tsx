import { useState } from 'react';
import { copy } from './copy';

type ReviewedPackage = {
  id: string;
  name: string;
  version: string;
  api: number;
  phpMin: number;
  phpMax: number;
  archive: string;
  publisher: string;
  reviewer: string;
  fingerprint: string;
  compatible: boolean;
};

type Approval = { archive: string; fingerprint: string; publisher: string };
type ReviewedState = {
  revision: number;
  paused: boolean;
  packages: ReviewedPackage[];
  enabled: Record<string, Approval> | [];
  csrf: string;
};

const endpoint = '/admin/extensions/reviewed-php';
const phpVersion = (id: number) => [Math.floor(id / 10000), Math.floor(id / 100) % 100, id % 100].join('.');

async function load(): Promise<ReviewedState | null> {
  const response = await fetch(endpoint, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return await response.json() as ReviewedState;
}

export function ReviewedPhpSettings() {
  const [state, setState] = useState<ReviewedState | null>();
  const [busy, setBusy] = useState(false);
  const [consent, setConsent] = useState('');
  const [error, setError] = useState(false);
  const [message, setMessage] = useState('');

  async function refresh() {
    setBusy(true);
    setError(false);
    try {
      setState(await load());
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  async function change(id: string, entry: ReviewedPackage | null) {
    if (!state) return;
    setBusy(true);
    setError(false);
    setMessage('');
    setConsent('');
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': state.csrf },
        cache: 'no-store',
        body: JSON.stringify({
          id,
          revision: state.revision,
          archive: entry?.archive ?? null,
          fingerprint: entry?.fingerprint ?? null,
          acknowledged: entry !== null && consent === entry.fingerprint,
        }),
      });
      setState(await load());
      if (!response.ok) throw new Error();
      setMessage(entry ? copy.reviewedEnabled : copy.reviewedDisabled);
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  const enabled = state && !Array.isArray(state.enabled) ? state.enabled : {};
  const visible = new Set(state?.packages.map(({ id, archive, fingerprint }) => `${id}/${archive}/${fingerprint}`));
  return (
    <section aria-labelledby="reviewed-php-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="reviewed-php-title" className="text-xl font-semibold">{copy.reviewedTitle}</h2>
      <p>{copy.reviewedDescription}</p>
      <p role="status">{message}</p>
      {error && <p role="alert">{copy.reviewedError}</p>}
      {state === undefined && <button className="control justify-self-start" disabled={busy}
        onClick={() => void refresh()}>{copy.reviewedOpen}</button>}
      {state === null && <p>{copy.extensionsRestricted}</p>}
      {state && <>
        {state.paused && <p>{copy.reviewedPaused}</p>}
        {state.packages.length === 0 && <p>{copy.reviewedNone}</p>}
        <ul className="grid gap-4">
          {Object.entries(enabled).filter(([id, { archive, fingerprint }]) =>
            !visible.has(`${id}/${archive}/${fingerprint}`)).map(([id]) => (
            <li className="grid min-w-0 gap-2 rounded-lg border border-line p-4" key={id}>
              <h3 className="font-semibold wrap-anywhere">{id}</h3>
              <p>{copy.reviewedUnavailable}</p>
              <button type="button" className="control justify-self-start" disabled={busy}
                onClick={() => void change(id, null)}>{copy.reviewedRevoke}</button>
            </li>
          ))}
          {state.packages.map((entry) => {
            const approval = enabled[entry.id];
            const selected = approval?.archive === entry.archive && approval.fingerprint === entry.fingerprint;
            const changedPublisher = approval !== undefined && approval.publisher !== entry.publisher;
            return <li className="grid min-w-0 gap-3 rounded-lg border border-line p-4" key={entry.archive}>
              <h3 className="font-semibold wrap-anywhere">{entry.name} · {entry.version}</h3>
              <p className="wrap-anywhere">{entry.id}</p>
              {!entry.compatible && <p>{copy.reviewedIncompatible}</p>}
              {changedPublisher && <p>{copy.reviewedPublisherChanged}</p>}
              {selected && <p>{state.paused || !entry.compatible ? copy.reviewedApprovalInactive : copy.reviewedEnabled}</p>}
              <details className="min-w-0">
                <summary>{copy.extensionDetails}</summary>
                <dl className="wrap-anywhere">
                  <dt>{copy.extensionHostApi}</dt><dd>{entry.api}</dd>
                  <dt>{copy.reviewedPhp}</dt><dd>{phpVersion(entry.phpMin)} – {phpVersion(entry.phpMax)}</dd>
                  <dt>{copy.reviewedPublisher}</dt><dd>{entry.publisher}</dd>
                  <dt>{copy.reviewedReviewer}</dt><dd>{entry.reviewer}</dd>
                  <dt>{copy.reviewedArchive}</dt><dd>{entry.archive}</dd>
                  <dt>{copy.reviewedFingerprint}</dt><dd>{entry.fingerprint}</dd>
                </dl>
              </details>
              {selected ? <button type="button" className="control justify-self-start" disabled={busy}
                onClick={() => void change(entry.id, null)}>{copy.reviewedRevoke}</button>
                : <>
                  <label className="flex items-start gap-2">
                    <input type="checkbox" checked={consent === entry.fingerprint}
                      disabled={busy || state.paused || !entry.compatible || changedPublisher}
                      onChange={(event) => setConsent(event.target.checked ? entry.fingerprint : '')} />
                    <span>{copy.reviewedAcknowledge}</span>
                  </label>
                  <button type="button" className="control justify-self-start"
                    disabled={busy || state.paused || !entry.compatible || changedPublisher || consent !== entry.fingerprint}
                    onClick={() => void change(entry.id, entry)}>
                    {approval ? copy.reviewedSwitch : copy.reviewedApprove}
                  </button>
                </>}
            </li>;
          })}
        </ul>
      </>}
    </section>
  );
}
