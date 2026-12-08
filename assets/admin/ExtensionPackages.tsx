import { useState } from 'react';
import type { FormEvent } from 'react';
import { localizePackageDiagnostic } from './localizePackageDiagnostic';
import { copy } from './copy';

type State = 'registered' | 'installed' | 'active';
type Action = 'install' | 'activate' | 'deactivate' | 'uninstall' | 'remove';
type Package = {
  manifest: {
    id: string;
    name: string;
    version: string;
    api: number;
    license: string;
    capabilities: string[];
    notice?: string;
    profile?: 'forest' | 'harbor';
    requires: Record<string, string>;
  };
  state: State;
  digest: string;
  licenseText: string;
  issues: string[];
};
type Catalog = { revision: number; packages: Package[]; csrf: string };
const endpoint = '/admin/extensions';
const availableActions: Record<State, Action[]> = {
  registered: ['install', 'remove'],
  installed: ['activate', 'uninstall'],
  active: ['deactivate'],
};
const actionLabels: Record<Action, string> = {
  install: copy.extensionInstall,
  activate: copy.extensionActivate,
  deactivate: copy.extensionDeactivate,
  uninstall: copy.extensionUninstall,
  remove: copy.extensionRemove,
};
const stateLabels: Record<State, string> = {
  registered: copy.extensionRegistered,
  installed: copy.extensionInstalled,
  active: copy.extensionActive,
};

async function load(): Promise<Catalog | null> {
  const response = await fetch(endpoint, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return await response.json() as Catalog;
}

export function ExtensionPackages() {
  const [catalog, setCatalog] = useState<Catalog | null>();
  const [busy, setBusy] = useState(false);
  const [grant, setGrant] = useState('');
  const [status, setStatus] = useState('');
  const [error, setError] = useState('');

  async function refresh() {
    setBusy(true);
    setError('');
    try {
      setCatalog(await load());
    } catch {
      setError(copy.extensionPackageError);
    } finally {
      setBusy(false);
    }
  }

  async function mutate(body: string | FormData, token: string) {
    setBusy(true);
    setStatus('');
    setError('');
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: {
          'X-Dusk-CSRF': token,
          ...(typeof body === 'string' ? { 'Content-Type': 'application/json' } : {}),
        },
        cache: 'no-store',
        body,
      });
      setCatalog(await load());
      setGrant('');
      if (response.ok) {
        setStatus(copy.extensionPackageSaved);
        return true;
      }
      const result: unknown = await response.json();
      const reason = typeof result === 'object' && result !== null && 'error' in result ? result.error : null;
      if (reason === 'trusted_php_requires_review') {
        setError(copy.extensionTrustedBlocked);
      } else if (response.status === 409) {
        setError(typeof reason === 'string' && reason !== 'Conflict' ? localizePackageDiagnostic(reason) : copy.extensionChanged);
      } else {
        setError(copy.extensionPackageError);
      }
    } catch {
      setCatalog(undefined);
      setError(copy.extensionPackageError);
    } finally {
      setBusy(false);
    }
    return false;
  }

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!catalog) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const file = data.get('package');
    if (!(file instanceof File) || file.size < 1 || file.size > 65536) {
      setError(copy.extensionZipSize);
      return;
    }
    data.set('revision', String(catalog.revision));
    if (await mutate(data, catalog.csrf)) form.reset();
  }

  function change(entry: Package, action: Action) {
    if (!catalog) return;
    if ((action === 'uninstall' || action === 'remove') && !confirm(copy.extensionConfirmRemoval)) return;
    void mutate(JSON.stringify({
      revision: catalog.revision,
      id: entry.manifest.id,
      version: entry.manifest.version,
      action,
      grants: action === 'activate' ? entry.manifest.capabilities : [],
    }), catalog.csrf);
  }

  return (
    <section aria-labelledby="extension-packages-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="extension-packages-title" className="text-xl font-semibold">{copy.extensionPackages}</h2>
      <p role="status">{status}</p>
      {error && <p role="alert">{error}</p>}
      {catalog === undefined && <button className="control justify-self-start" disabled={busy}
        onClick={() => void refresh()}>{copy.extensionOpenPackages}</button>}
      {catalog === null && <p>{copy.extensionsRestricted}</p>}
      {catalog && <>
        <form className="grid gap-3" onSubmit={(event) => void upload(event)}>
          <label className="grid gap-1">
            {copy.extensionArchive}
            <input className="control max-w-full" name="package" type="file" accept=".zip,application/zip" required />
          </label>
          <p>{copy.extensionZipSize}</p>
          <button type="submit" className="control justify-self-start" disabled={busy}>
            {copy.extensionRegister}
          </button>
        </form>
        {catalog.packages.length === 0 && <p>{copy.extensionNoPackages}</p>}
        <ul className="grid gap-4">
          {catalog.packages.map((entry) => {
            const manifest = entry.manifest;
            const key = `${manifest.id}@${manifest.version}`;
            return <li key={key} className="grid min-w-0 gap-3 rounded-lg border border-line p-4">
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 className="font-semibold wrap-anywhere">{manifest.name}</h3>
                <span>{stateLabels[entry.state]}</span>
              </div>
              <p className="wrap-anywhere">{manifest.id} · {manifest.version} · {manifest.profile ? copy.extensionThemeKind : copy.extensionRestrictedKind}</p>
              <p className="wrap-anywhere">{manifest.profile
                ? (manifest.profile === 'forest' ? copy.extensionForestProfile : copy.extensionHarborProfile)
                : manifest.notice}</p>
              {entry.issues.length > 0 && <ul className="list-disc space-y-1 ps-5">
                {entry.issues.map((issue) => <li key={issue}>{localizePackageDiagnostic(issue)}</li>)}
              </ul>}
              <details className="min-w-0">
                <summary>{copy.extensionDetails}</summary>
                <p className="wrap-anywhere">SHA-256 {entry.digest}</p>
                <p>{copy.extensionLicense} {manifest.license} · {copy.extensionHostApi} {manifest.api}</p>
                {Object.keys(manifest.requires).length > 0 && <>
                  <p>{copy.extensionDependencies}</p>
                  <ul className="list-disc ps-5">
                    {Object.entries(manifest.requires).map(([id, version]) =>
                      <li key={id} className="wrap-anywhere">{id} {version}</li>)}
                  </ul>
                </>}
                <pre className="max-h-48 overflow-auto whitespace-pre-wrap wrap-anywhere">{entry.licenseText}</pre>
              </details>
              {entry.state === 'installed' && <label className="flex items-start gap-2">
                <input type="checkbox" checked={grant === key} disabled={busy || entry.issues.length > 0}
                  onChange={(event) => setGrant(event.target.checked ? key : '')} />
                <span>{manifest.profile ? copy.extensionAllowTheme : copy.extensionAllowNotice}</span>
              </label>}
              <div className="flex flex-wrap gap-2">
                {availableActions[entry.state].map((action) => <button key={action} type="button" className="control"
                  disabled={busy || (action === 'activate' && (grant !== key || entry.issues.length > 0))}
                  onClick={() => change(entry, action)}>{actionLabels[action]}</button>)}
              </div>
            </li>;
          })}
        </ul>
      </>}
    </section>
  );
}
