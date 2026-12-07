import { useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

type Link = { id: string; title: string; url: string };
type Result = { revision: number; selected: string[]; resolved: Link[]; choices: Link[]; before: string | null; csrf: string };

async function getNavigation(before?: string): Promise<Result> {
  const query = before ? `?before=${encodeURIComponent(before)}` : '';
  const response = await fetch(`/admin/navigation${query}`, { cache: 'no-store' });
  if (!response.ok) throw new Error();
  return await response.json() as Result;
}

export function SiteNavigation() {
  const [result, setResult] = useState<Result | null>(null);
  const [draft, setDraft] = useState<string[]>([]);
  const [choice, setChoice] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  async function load(before?: string) {
    setBusy(true);
    setError('');
    try {
      const current = await getNavigation(before);
      if (before && result) {
        setResult({ ...result, choices: [...result.choices, ...current.choices], before: current.before, csrf: current.csrf });
      } else {
        setResult(current);
        setDraft(current.selected);
        setChoice('');
      }
    } catch {
      setError(copy.navigationLoadFailed);
    } finally {
      setBusy(false);
    }
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!result || busy) return;
    setBusy(true);
    setError('');
    setMessage('');
    try {
      const response = await fetch('/admin/navigation', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': result.csrf },
        cache: 'no-store',
        body: JSON.stringify({ revision: result.revision, items: draft }),
      });
      if (response.ok) {
        setMessage(copy.navigationSaved);
        const fresh = await getNavigation();
        setResult(fresh);
        setDraft(fresh.selected);
      } else {
        setError(response.status === 409 ? copy.navigationChanged : copy.navigationSaveFailed);
        const fresh = await getNavigation();
        setResult({ ...result, csrf: fresh.csrf });
      }
    } catch {
      setError(copy.navigationSaveFailed);
    } finally {
      setBusy(false);
    }
  }

  function move(index: number, direction: number) {
    const next = [...draft];
    const target = index + direction;
    [next[index], next[target]] = [next[target], next[index]];
    setDraft(next);
  }

  const links = new Map([...result?.resolved ?? [], ...result?.choices ?? []].map((link) => [link.id, link]));

  return (
    <section aria-labelledby="site-navigation-title" aria-busy={busy}
      className="mt-6 grid max-w-2xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="site-navigation-title" className="text-xl font-semibold">{copy.siteNavigation}</h2>
      {error && <p role="alert">{error}</p>}
      {message && <p role="status">{message}</p>}
      {!result && <button type="button" className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.manageNavigation}</button>}
      {result && <form method="post" action="/admin/navigation" className="grid gap-3" onSubmit={(event) => void save(event)}>
        {draft.length === 0 && <p>{copy.noMenuLinks}</p>}
        <ol className="grid gap-2">
          {draft.map((id, index) => <li key={id}
            className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2">
            <span className="wrap-anywhere">{links.get(id)?.title ?? copy.unavailableDestination}</span>
            <div className="flex flex-wrap gap-2">
              <button type="button" className="control" disabled={busy || index === 0}
                onClick={() => move(index, -1)}>{copy.moveBlockUp}</button>
              <button type="button" className="control" disabled={busy || index === draft.length - 1}
                onClick={() => move(index, 1)}>{copy.moveBlockDown}</button>
              <button type="button" className="control" disabled={busy}
                onClick={() => setDraft(draft.filter((selected) => selected !== id))}>{copy.removeMenuLink}</button>
            </div>
          </li>)}
        </ol>
        <label className="grid gap-1">
          {copy.menuDestination}
          <select className="control" value={choice} onChange={(event) => setChoice(event.target.value)}>
            <option value="">{copy.chooseMenuDestination}</option>
            {result.choices.filter((link) => !draft.includes(link.id)).map((link) =>
              <option key={link.id} value={link.id}>{link.title} · {link.url}</option>)}
          </select>
        </label>
        <div className="flex flex-wrap gap-2">
          <button type="button" className="control" disabled={busy || !choice || draft.length >= 16}
            onClick={() => { setDraft([...draft, choice]); setChoice(''); }}>{copy.addMenuLink}</button>
          {result.before && <button type="button" className="control" disabled={busy}
            onClick={() => void load(result.before ?? undefined)}>{copy.moreMenuDestinations}</button>}
          {error && <button type="button" className="control" disabled={busy}
            onClick={() => void load()}>{copy.reloadNavigation}</button>}
        </div>
        <button className="control justify-self-start" disabled={busy}>{copy.saveNavigation}</button>
      </form>}
    </section>
  );
}
