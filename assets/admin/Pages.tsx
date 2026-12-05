import { useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

type Page = { id: string; slug: string; revision: string; title: string; published: boolean };
type Result = { pages: Page[]; before: string | null; csrf: string; current?: string };

async function fetchPages(before?: string): Promise<Result> {
  const query = before ? `?before=${encodeURIComponent(before)}` : '';
  const response = await fetch(`/admin/pages${query}`, { cache: 'no-store' });
  if (!response.ok) throw new Error();
  return { ...await response.json() as Result, current: before };
}

export function Pages() {
  const [result, setResult] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  async function load(before?: string) {
    setBusy(true);
    setError('');
    try {
      setResult(await fetchPages(before));
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function submit(
    path: string,
    input: { slug: string; title: string; body: string } | { revision: string },
    success: string,
    form?: HTMLFormElement,
  ) {
    if (!result || busy) return;
    setBusy(true);
    setMessage('');
    setError('');
    try {
      const response = await fetch(path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': result.csrf },
        cache: 'no-store',
        body: JSON.stringify(input),
      });
      if (response.ok) {
        form?.reset();
        setMessage(success);
      } else {
        setError(response.status === 409 ? copy.pageSlugTaken : copy.pageSaveError);
      }
      setResult(await fetchPages());
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    const slug = values.get('slug');
    const title = values.get('title');
    const body = values.get('body');
    if (typeof slug === 'string' && typeof title === 'string' && typeof body === 'string') {
      void submit('/admin/pages', { slug, title, body }, copy.pageDraftSaved, form);
    }
  }

  return (
    <section aria-labelledby="pages-title" aria-busy={busy}
      className="mt-6 grid max-w-2xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="pages-title" className="text-xl font-semibold">{copy.pages}</h2>
      {error && <p role="alert">{error}</p>}
      {message && <p role="status">{message}</p>}
      {!result && <button className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.managePages}</button>}
      {result && <>
        <form className="grid gap-3" method="post" action="/admin/pages" onSubmit={create}>
          <label className="grid gap-1">
            {copy.pageTitle}
            <input className="control" required name="title" maxLength={200} />
          </label>
          <label className="grid gap-1">
            {copy.pageSlug}
            <input className="control" required name="slug" maxLength={80}
              pattern="[a-z0-9]+(?:-[a-z0-9]+)*" aria-describedby="page-slug-help" />
          </label>
          <p id="page-slug-help" className="text-sm text-muted">{copy.pageSlugHint}</p>
          <label className="grid gap-1">
            {copy.pageBody}
            <textarea className="control min-h-32" name="body" maxLength={8000} />
          </label>
          <button className="control justify-self-start" disabled={busy}>{copy.savePageDraft}</button>
        </form>
        {result.pages.length === 0 && <p>{copy.noPages}</p>}
        <ul className="grid gap-2">
          {result.pages.map((page) => <li key={page.id}
            className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2">
            <span className="min-w-0 wrap-anywhere font-semibold">{page.title}</span>
            {page.published
              ? <a className="control" href={`/pages/${encodeURIComponent(page.slug)}`}
                aria-label={`${copy.viewPage} ${page.title}`}>{copy.viewPage}</a>
              : <button className="control" type="button" disabled={busy}
                aria-label={`${copy.publishPage} ${page.title}`}
                onClick={() => void submit(`/admin/pages/${page.id}/publish`, { revision: page.revision },
                  copy.pagePublished)}>{copy.publishPage}</button>}
          </li>)}
        </ul>
        <div className="flex flex-wrap gap-2">
          {(result.current || error) && <button type="button" className="control" disabled={busy}
            onClick={() => void load()}>{copy.firstPages}</button>}
          {result.before && <button type="button" className="control" disabled={busy}
            onClick={() => void load(result.before ?? undefined)}>{copy.earlierPages}</button>}
        </div>
      </>}
    </section>
  );
}
