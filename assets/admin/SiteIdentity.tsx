import { useState } from 'react';
import { copy, siteAppearanceChoices } from './copy';

type Appearance = {
  name: string;
  tagline: string;
  mode: string;
  palette: string;
  layout: string;
  logo: string | null;
};
type PortableAppearance = Omit<Appearance, 'logo'>;

function parseAppearanceTransfer(value: unknown): PortableAppearance {
  if (
    typeof value !== 'object' || value === null || Array.isArray(value) || Object.keys(value).length !== 3
    || !('format' in value) || value.format !== 'dusk-appearance' || !('schema' in value) || value.schema !== 1
    || !('appearance' in value) || typeof value.appearance !== 'object' || value.appearance === null
    || Array.isArray(value.appearance) || Object.keys(value.appearance).length !== 5
  ) throw new Error();

  const appearance = value.appearance;
  if (
    !('name' in appearance) || typeof appearance.name !== 'string' || appearance.name.trim() === ''
    || appearance.name.length > 80 || !('tagline' in appearance) || typeof appearance.tagline !== 'string'
    || appearance.tagline.length > 200
    || !('mode' in appearance) || typeof appearance.mode !== 'string'
    || !Object.hasOwn(siteAppearanceChoices.mode.choices, appearance.mode)
    || !('palette' in appearance) || typeof appearance.palette !== 'string'
    || !Object.hasOwn(siteAppearanceChoices.palette.choices, appearance.palette)
    || !('layout' in appearance) || typeof appearance.layout !== 'string'
    || !Object.hasOwn(siteAppearanceChoices.layout.choices, appearance.layout)
  ) throw new Error();

  return {
    name: appearance.name, tagline: appearance.tagline, mode: appearance.mode,
    palette: appearance.palette, layout: appearance.layout,
  };
}

type Media = { id: string; alt: string };
type Identity = { revision: number; appearance: Appearance; media: Media[]; csrf: string };
const endpoint = '/admin/site-identity';

async function readIdentity(): Promise<Identity | null> {
  const response = await fetch(endpoint, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return await response.json() as Identity;
}

export function SiteIdentity() {
  const [identity, setIdentity] = useState<Identity | null>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [status, setStatus] = useState('');
  const [staged, setStaged] = useState<PortableAppearance>();
  const [previewRevision, setPreviewRevision] = useState(0);

  async function load() {
    setBusy(true);
    setError('');
    try {
      setIdentity(await readIdentity());
    } catch {
      setError(copy.siteAppearanceError);
    } finally {
      setBusy(false);
    }
  }

  async function save(form: FormData) {
    if (!identity) return;
    const appearance = Object.fromEntries(form);
    if (appearance.logo === '') delete appearance.logo;
    setBusy(true);
    setError('');
    setStatus('');
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': identity.csrf },
        cache: 'no-store',
        body: JSON.stringify({ revision: identity.revision, appearance: { logo: null, ...appearance } }),
      });
      setIdentity(await readIdentity());
      if (!response.ok) {
        setError(response.status === 409 ? copy.siteAppearanceConflict : copy.siteAppearanceError);
      } else {
        setStaged(undefined);
        setStatus(copy.siteAppearanceSaved);
      }
    } catch {
      setIdentity(undefined);
      setError(copy.siteAppearanceError);
    } finally {
      setBusy(false);
    }
  }

  async function stage(file: File | undefined) {
    if (!file) return;
    setError('');
    setStatus('');
    setBusy(true);
    try {
      if (file.size === 0 || file.size > 4096) throw new Error();
      const selected: unknown = JSON.parse(await file.text());
      setStaged(parseAppearanceTransfer(selected));
      setPreviewRevision((revision) => revision + 1);
      setStatus(copy.siteAppearanceTransferReady);
    } catch {
      setError(copy.siteAppearanceTransferInvalid);
    } finally {
      setBusy(false);
    }
  }

  function download() {
    if (!identity) return;
    const { name, tagline, mode, palette, layout } = identity.appearance;
    const data = { format: 'dusk-appearance', schema: 1, appearance: { name, tagline, mode, palette, layout } };
    const source = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
    const link = document.createElement('a');
    link.href = source;
    link.download = 'dusk-appearance.json';
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(source), 1000);
  }

  const appearance = staged ?? identity?.appearance;

  return (
    <section aria-labelledby="site-identity-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="site-identity-title" className="text-xl font-semibold">{copy.siteAppearanceTitle}</h2>
      {status && <p role="status">{status}</p>}
      {error && <p role="alert">{error}</p>}
      {identity === undefined && <button className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.siteAppearanceOpen}</button>}
      {identity === null && <p>{copy.siteAppearanceOwner}</p>}
      {identity && appearance && <>
      <details>
        <summary>{copy.siteAppearanceTransfer}</summary>
        <div className="mt-3 grid gap-3">
          <p>{copy.siteAppearanceTransferHelp}</p>
          <button type="button" className="control justify-self-start" disabled={busy}
            onClick={download}>{copy.siteAppearanceDownload}</button>
          <label className="grid gap-1">
            {copy.siteAppearanceFile}
            <input className="control w-full" type="file" accept=".json,application/json" disabled={busy}
              onChange={(event) => {
                const file = event.currentTarget.files?.[0];
                event.currentTarget.value = '';
                void stage(file);
              }} />
          </label>
        </div>
      </details>
      <form className="grid gap-3" key={`${identity.revision}:${previewRevision}`} onSubmit={(event) => {
        event.preventDefault();
        void save(new FormData(event.currentTarget));
      }}>
        <label className="grid gap-1">
          {copy.siteName}
          <input className="control" required name="name" maxLength={80} defaultValue={appearance.name} />
        </label>
        <label className="grid gap-1">
          {copy.siteTagline}
          <input className="control" name="tagline" maxLength={200} defaultValue={appearance.tagline} />
        </label>
        <label className="grid min-w-0 gap-1">
          {copy.siteLogo}
          <select className="control w-full" name="logo" defaultValue={identity.appearance.logo ?? ''}>
            <option value="">{copy.siteNoLogo}</option>
            {identity.appearance.logo && !identity.media.some(({ id }) => id === identity.appearance.logo)
              && <option value={identity.appearance.logo}>{copy.siteCurrentLogo}</option>}
            {identity.media.map(({ id, alt }) =>
              <option key={id} value={id}>{alt ? `${alt} · ${id.slice(-8)}` : id}</option>)}
          </select>
        </label>
        <p className="text-sm text-muted">{copy.siteLogoPublic}</p>
        <div className="grid gap-3 sm:grid-cols-3">
          {Object.entries(siteAppearanceChoices).map(([field, { label, choices }]) => (
            <label key={field} className="grid min-w-0 gap-1">
              {label}
              <select className="control" name={field}
                defaultValue={appearance[field as keyof typeof siteAppearanceChoices]}>
                {Object.entries(choices).map(([key, text]) => <option value={key} key={key}>{text}</option>)}
              </select>
            </label>
          ))}
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="submit" className="control" disabled={busy}>{copy.siteAppearanceSave}</button>
          {staged && <button type="button" className="control" disabled={busy} onClick={() => {
            setStaged(undefined);
            setPreviewRevision((revision) => revision + 1);
            setStatus('');
          }}>{copy.siteAppearanceDiscard}</button>}
        </div>
      </form></>}
    </section>
  );
}
