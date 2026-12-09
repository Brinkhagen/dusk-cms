import { useState } from 'react';
import { copy, siteAppearanceChoices, standardThemeDescriptions } from './copy';

type ThemeId = keyof typeof standardThemeDescriptions;
type Options = { mode: string; palette: string; layout: string };
type Gallery = {
  revision: number;
  active: ThemeId;
  available: ThemeId[];
  settings: Partial<Record<ThemeId, Options>>;
  csrf: string;
};

const themes = [
  { id: 'brinkhagen.default', name: 'DUSK Default 2027', sample: 'default' },
  { id: 'brinkhagen.horizon', name: 'DUSK Horizon', sample: 'horizon' },
  { id: 'brinkhagen.studio', name: 'DUSK Studio', sample: 'studio' },
  { id: 'brinkhagen.journal', name: 'DUSK Journal', sample: 'journal' },
] as const;
const endpoint = '/admin/themes';

async function readGallery(): Promise<Gallery | null> {
  const response = await fetch(endpoint, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();

  return await response.json() as Gallery;
}

export function StandardThemes() {
  const [gallery, setGallery] = useState<Gallery | null>();
  const [selected, setSelected] = useState<ThemeId | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [status, setStatus] = useState('');

  async function load() {
    setBusy(true);
    setError('');
    try {
      setGallery(await readGallery());
    } catch {
      setError(copy.standardThemeError);
    } finally {
      setBusy(false);
    }
  }

  async function mutate(theme: ThemeId, action: 'activate' | 'configure' | 'reset', options: Options | null = null) {
    if (!gallery) return;
    if (action === 'reset' && !confirm(copy.standardThemeResetConfirm)) return;
    setBusy(true);
    setError('');
    setStatus('');
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': gallery.csrf },
        cache: 'no-store',
        body: JSON.stringify({ revision: gallery.revision, theme, action, options }),
      });
      setGallery(await readGallery());
      if (!response.ok) {
        setError(response.status === 409 ? copy.siteAppearanceConflict : copy.standardThemeError);
      } else {
        setStatus(copy.standardThemeSaved);
      }
    } catch {
      setGallery(undefined);
      setError(copy.standardThemeError);
    } finally {
      setBusy(false);
    }
  }

  const theme = themes.find(({ id }) => id === selected);
  const defaultLayout = theme?.sample === 'journal' ? 'list' : 'grid';
  const options = theme && (gallery?.settings[theme.id]
    ?? { mode: 'light', palette: 'ink', layout: theme.sample === 'default' ? 'product' : defaultLayout });

  return (
    <section aria-labelledby="standard-themes-title" aria-busy={busy}
      className="mt-6 grid max-w-4xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="standard-themes-title" className="text-xl font-semibold">{copy.standardThemes}</h2>
      <p role="status">{status}</p>
      {error && <p role="alert">{error}</p>}
      {gallery === undefined && <button className="control justify-self-start" type="button" disabled={busy}
        onClick={() => void load()}>{copy.standardThemesOpen}</button>}
      {gallery === null && <p>{copy.siteAppearanceOwner}</p>}
      {gallery && <>
        <ul className="grid gap-4 sm:grid-cols-2">
          {themes.filter(({ id }) => gallery.available.includes(id)).map(({ id, name, sample }) => (
            <li key={id} className="grid min-w-0 content-start gap-3 rounded-xl border border-line p-4">
              <div aria-hidden="true" className="standard-theme-thumbnail" data-sample={sample}>
                <span /><span /><span /><span />
              </div>
              <h3 className="font-semibold">{name}</h3>
              <p>{standardThemeDescriptions[id]}</p>
              {id === 'brinkhagen.default' && <p className="text-sm text-muted">{copy.standardThemeFallback}</p>}
              {gallery.active === id && <p className="text-sm font-semibold text-action">{copy.standardThemeActive}</p>}
              <div className="flex flex-wrap gap-2">
                <a className="control" href={`${endpoint}/${id}/preview`} target="_blank" rel="noopener"
                  aria-label={`${copy.standardThemePreview} ${name}`}>{copy.standardThemePreview}</a>
                <button className="control" type="button" disabled={busy}
                  aria-expanded={selected === id} aria-label={`${copy.standardThemeConfigure} ${name}`}
                  onClick={() => setSelected(selected === id ? null : id)}>{copy.standardThemeConfigure}</button>
                <button className="control" type="button" disabled={busy || gallery.active === id}
                  aria-label={`${copy.standardThemeActivate} ${name}`}
                  onClick={() => void mutate(id, 'activate')}>{copy.standardThemeActivate}</button>
              </div>
            </li>
          ))}
        </ul>
        {theme && options && <form key={`${theme.id}:${gallery.revision}`}
          className="grid gap-3 rounded-lg border border-line p-4" onSubmit={(event) => {
            event.preventDefault();
            const data = new FormData(event.currentTarget);
            const mode = data.get('mode');
            const palette = data.get('palette');
            const layout = data.get('layout');
            if (typeof mode === 'string' && typeof palette === 'string' && typeof layout === 'string') {
              void mutate(theme.id, 'configure', { mode, palette, layout });
            }
          }}>
          <h3 className="font-semibold">{theme.name}</h3>
          <div className="grid gap-3 sm:grid-cols-3">
            {Object.entries(siteAppearanceChoices).map(([field, { label, choices }]) => (
              <label key={field} className="grid min-w-0 gap-1">
                {label}
                <select className="control" name={field} defaultValue={field === 'layout' && theme.sample !== 'default' && ['showcase', 'product'].includes(options.layout)
                    ? defaultLayout : options[field as keyof Options]}>
                  {Object.entries(choices)
                    .filter(([key]) => field !== 'layout' || theme.sample === 'default' || key === 'grid' || key === 'list')
                    .map(([key, text]) => <option value={key} key={key}>{text}</option>)}
                </select>
              </label>
            ))}
          </div>
          <div className="flex flex-wrap gap-2">
            <button type="submit" className="control" disabled={busy}>{copy.siteAppearanceSave}</button>
            <button type="button" className="control" disabled={busy}
              onClick={() => void mutate(theme.id, 'reset')}>{copy.standardThemeReset}</button>
          </div>
        </form>}
      </>}
    </section>
  );
}
