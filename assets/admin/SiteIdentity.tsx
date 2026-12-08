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
        setStatus(copy.siteAppearanceSaved);
      }
    } catch {
      setIdentity(undefined);
      setError(copy.siteAppearanceError);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="site-identity-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="site-identity-title" className="text-xl font-semibold">{copy.siteAppearanceTitle}</h2>
      {status && <p role="status">{status}</p>}
      {error && <p role="alert">{error}</p>}
      {identity === undefined && <button className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.siteAppearanceOpen}</button>}
      {identity === null && <p>{copy.siteAppearanceOwner}</p>}
      {identity && <form className="grid gap-3" key={identity.revision} onSubmit={(event) => {
        event.preventDefault();
        void save(new FormData(event.currentTarget));
      }}>
        <label className="grid gap-1">
          {copy.siteName}
          <input className="control" required name="name" maxLength={80} defaultValue={identity.appearance.name} />
        </label>
        <label className="grid gap-1">
          {copy.siteTagline}
          <input className="control" name="tagline" maxLength={200} defaultValue={identity.appearance.tagline} />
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
                defaultValue={identity.appearance[field as keyof typeof siteAppearanceChoices]}>
                {Object.entries(choices).map(([key, text]) => <option value={key} key={key}>{text}</option>)}
              </select>
            </label>
          ))}
        </div>
        <button type="submit" className="control justify-self-start" disabled={busy}>{copy.siteAppearanceSave}</button>
      </form>}
    </section>
  );
}
