import { useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

type Page = { id: string; slug: string; revision: string; title: string; published: boolean; pending: boolean };
type Result = { pages: Page[]; before: string | null; csrf: string; current?: string; trashed: boolean };
type Draft = { id: string; slug: string; title: string; body: string; revision: string };
type Revision = { id: string; title: string; createdAt: string; draft: boolean; published: boolean };
type History = { page: Page; revisions: Revision[]; draft: string; before: string | null; current?: string };

async function fetchPages(before?: string, trashed = false): Promise<Result> {
  const query = new URLSearchParams({ trash: trashed ? '1' : '0' });
  if (before) query.set('before', before);
  const response = await fetch(`/admin/pages?${query}`, { cache: 'no-store' });
  if (!response.ok) throw new Error();
  return { ...await response.json() as Result, current: before, trashed };
}

export function Pages() {
  const [result, setResult] = useState<Result | null>(null);
  const [editing, setEditing] = useState<Draft | null>(null);
  const [history, setHistory] = useState<History | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  async function load(before?: string, trashed = result?.trashed ?? false) {
    setBusy(true);
    setError('');
    try {
      setResult(await fetchPages(before, trashed));
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function openDraft(id: string) {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      const response = await fetch(`/admin/pages/${id}`, { cache: 'no-store' });
      if (!response.ok) throw new Error();
      const { draft, csrf } = await response.json() as { draft: Omit<Draft, 'id'>; csrf: string };
      setEditing({ id, ...draft });
      setResult((current) => current && { ...current, csrf });
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function openHistory(page: Page, before?: string) {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      const query = before ? `?before=${encodeURIComponent(before)}` : '';
      const response = await fetch(`/admin/pages/${page.id}/revisions${query}`, { cache: 'no-store' });
      if (!response.ok) throw new Error();
      const { revisions, draft, before: next, csrf } = await response.json() as Omit<History, 'page'> & { csrf: string };
      setHistory({ page, revisions, draft, before: next, current: before });
      setResult((current) => current && { ...current, csrf });
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function submit(
    path: string,
    input: { slug: string; title: string; body: string } |
      { revision: string; title?: string; body?: string; source?: string; trashed?: boolean },
    success: string,
    onSuccess?: () => void,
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
        onSuccess?.();
        setMessage(success);
      } else {
        setError(response.status === 409 && ('revision' in input) ? copy.pageDraftConflict :
          response.status === 409 ? copy.pageSlugTaken : copy.pageSaveError);
      }
      setResult(await fetchPages(undefined, result.trashed));
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  function changeTrash(page: Page, trashed: boolean) {
    if (trashed && !confirm(copy.confirmPageTrash)) return;
    void submit(`/admin/pages/${page.id}/trash`, { revision: page.revision, trashed },
      trashed ? copy.pageTrashed : copy.pageUntrashed, () => {
        if (editing?.id === page.id) setEditing(null);
        if (history?.page.id === page.id) setHistory(null);
      });
  }

  function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    const slug = values.get('slug');
    const title = values.get('title');
    const body = values.get('body');
    if (editing && typeof title === 'string' && typeof body === 'string') {
      void submit(`/admin/pages/${editing.id}`, { revision: editing.revision, title, body }, copy.pageDraftSaved,
        () => setEditing(null));
      return;
    }
    if (typeof slug === 'string' && typeof title === 'string' && typeof body === 'string') {
      void submit('/admin/pages', { slug, title, body }, copy.pageDraftSaved, () => form.reset());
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
        <button type="button" className="control justify-self-start" disabled={busy} onClick={() => {
          setEditing(null);
          setHistory(null);
          void load(undefined, !result.trashed);
        }}>{result.trashed ? copy.activePages : copy.pageTrash}</button>
        {!result.trashed && <form key={editing ? `${editing.id}:${editing.revision}` : 'new'} className="grid gap-3" method="post"
          action={editing ? `/admin/pages/${editing.id}` : '/admin/pages'} onSubmit={create}>
          <label className="grid gap-1">
            {copy.pageTitle}
            <input className="control" required name="title" maxLength={200} defaultValue={editing?.title} />
          </label>
          {!editing && <label className="grid gap-1">
            {copy.pageSlug}
            <input className="control" required name="slug" maxLength={80}
              pattern="[a-z0-9]+(?:-[a-z0-9]+)*" aria-describedby="page-slug-help" />
          </label>}
          {!editing && <p id="page-slug-help" className="text-sm text-muted">{copy.pageSlugHint}</p>}
          <div className="grid gap-1">
            <label htmlFor="page-draft-body">{copy.pageBody}</label>
            <textarea id="page-draft-body" className="control min-h-32" name="body" maxLength={8000}
              defaultValue={editing?.body} />
          </div>
          <div className="flex flex-wrap gap-2">
            <button className="control" disabled={busy}>{copy.savePageDraft}</button>
            {editing && <button className="control" type="button" disabled={busy}
              onClick={() => { setEditing(null); setError(''); }}>{copy.cancelPageEdit}</button>}
          </div>
        </form>}
        {result.pages.length === 0 && <p>{result.trashed ? copy.noTrashedPages : copy.noPages}</p>}
        <ul className="grid gap-2">
          {result.pages.map((page) => <li key={page.id}
            className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2">
            <span className="min-w-0 wrap-anywhere font-semibold">{page.title}</span>
            {result.trashed ? <button className="control" type="button" disabled={busy}
              aria-label={`${copy.untrashPage} ${page.title}`}
              onClick={() => changeTrash(page, false)}>{copy.untrashPage}</button> :
            <div className="flex flex-wrap gap-2">
              <button className="control" type="button" disabled={busy}
                aria-label={`${copy.editPage} ${page.title}`}
                onClick={() => void openDraft(page.id)}>{copy.editPage}</button>
              <button className="control" type="button" disabled={busy}
                aria-label={`${copy.pageHistory} ${page.title}`}
                onClick={() => void openHistory(page)}>{copy.pageHistory}</button>
              {page.published && <a className="control" href={`/pages/${encodeURIComponent(page.slug)}`}
                aria-label={`${copy.viewPage} ${page.title}`}>{copy.viewPage}</a>}
              {(!page.published || page.pending) && <button className="control" type="button" disabled={busy}
                aria-label={`${copy.publishPage} ${page.title}`}
                onClick={() => void submit(`/admin/pages/${page.id}/publish`, { revision: page.revision },
                  copy.pagePublished)}>{copy.publishPage}</button>}
              <button className="control" type="button" disabled={busy}
                aria-label={`${copy.trashPage} ${page.title}`}
                onClick={() => changeTrash(page, true)}>{copy.trashPage}</button>
            </div>}
          </li>)}
        </ul>
        {history && <section aria-labelledby="page-revisions-title" className="grid gap-3 border-t border-line pt-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h3 id="page-revisions-title" className="font-semibold">{copy.pageHistory} · {history.page.title}</h3>
            <button type="button" className="control" disabled={busy}
              onClick={() => setHistory(null)}>{copy.closePageHistory}</button>
          </div>
          <ul className="grid gap-2">
            {history.revisions.map((revision) => <li key={revision.id} className="grid gap-2 rounded-lg border border-line p-3">
              <strong className="wrap-anywhere">{revision.title}</strong>
              <time className="text-sm text-muted" dateTime={revision.createdAt}>
                {new Date(revision.createdAt).toLocaleString()}
              </time>
              {revision.draft && <span>{copy.currentPageDraft}</span>}
              {revision.published && <span>{copy.currentPagePublication}</span>}
              {!revision.draft && <button type="button" className="control justify-self-start" disabled={busy}
                aria-label={`${copy.restorePageRevision} ${revision.title}`}
                onClick={() => {
                  if (confirm(copy.confirmPageRestore)) {
                    void submit(`/admin/pages/${history.page.id}/revisions`,
                      { revision: history.draft, source: revision.id }, copy.pageRevisionRestored, () => {
                        if (editing?.id === history.page.id) setEditing(null);
                        setHistory(null);
                      });
                  }
                }}>{copy.restorePageRevision}</button>}
            </li>)}
          </ul>
          <div className="flex flex-wrap gap-2">
            {history.current && <button type="button" className="control" disabled={busy}
              onClick={() => void openHistory(history.page)}>{copy.firstPageRevisions}</button>}
            {history.before && <button type="button" className="control" disabled={busy}
              onClick={() => void openHistory(history.page, history.before ?? undefined)}>{copy.earlierPageRevisions}</button>}
          </div>
        </section>}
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
