import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';
import { ContentBlocksEditor, editableBlock, maxBlocks } from './ContentBlocksEditor';
import type { ContentBlock, EditableBlock } from './ContentBlocksEditor';
import { WordPressAssessment } from './WordPressAssessment';
import { DraftPreview } from './DraftPreview';

type Page = { id: string; slug: string; revision: string; title: string; published: boolean; pending: boolean; translated: boolean };
type Result = { pages: Page[]; before: string | null; csrf: string; previewCsrf: string; current?: string; trashed: boolean };
type SeoDraft = { title: string; description: string; index: boolean };
type Draft = {
  id: string; slug: string; title: string; body: string; revision: string;
  category: string; tags: string[]; blocks: ContentBlock[]; seo: SeoDraft;
};
type Revision = { id: string; title: string; createdAt: string; draft: boolean; published: boolean };
type History = { page: Page; revisions: Revision[]; draft: string; before: string | null; current?: string };
type Collection = 'pages' | 'posts';
type ContentLanguage = 'en' | 'de';

function localePath(path: string, language: ContentLanguage): string {
  return `${path}${path.includes('?') ? '&' : '?'}locale=${language}`;
}

async function fetchPages(collection: Collection, language: ContentLanguage, before?: string, trashed = false): Promise<Result> {
  const query = new URLSearchParams({ locale: language, trash: trashed ? '1' : '0' });
  if (before) query.set('before', before);
  const response = await fetch(`/admin/${collection}?${query}`, { cache: 'no-store' });
  if (!response.ok) throw new Error();
  return { ...await response.json() as Result, current: before, trashed };
}

export function Pages({ fixedCollection, focusSeo = false }: { fixedCollection?: Collection; focusSeo?: boolean }) {
  const formId = useId();
  const [collection, setCollection] = useState<Collection>(fixedCollection ?? 'pages');
  const [language, setLanguage] = useState<ContentLanguage>('en');
  const [translation, setTranslation] = useState<Page>();
  const targetLanguage = language === 'en' ? 'de' : 'en';
  const [result, setResult] = useState<Result | null>(null);
  const [editing, setEditing] = useState<Draft | null>(null);
  const [blocks, setBlocks] = useState<EditableBlock[]>([]);
  const [history, setHistory] = useState<History | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const adminPath = `/admin/${collection}`;
  const editorTitle = useRef<HTMLInputElement>(null);
  const draftForm = useRef<HTMLFormElement>(null);
  const edited = useRef(false);
  function mayDiscard() {
    if (edited.current && !window.confirm(copy.unsavedLeave)) return false;
    edited.current = false;
    draftForm.current?.reset();
    return true;
  }

  useEffect(() => {
    if (translation && result && !busy) editorTitle.current?.focus();
  }, [translation, result, busy]);

  async function load(before?: string, trashed = result?.trashed ?? false, target = collection, locale = language) {
    setBusy(true);
    setError('');
    try {
      setResult(await fetchPages(target, locale, before, trashed));
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  function chooseCollection(target: Collection) {
    if (target === collection || !mayDiscard()) return;
    setCollection(target);
    setTranslation(undefined);
    setResult(null);
    setEditing(null);
    setBlocks([]);
    setHistory(null);
    setMessage('');
    void load(undefined, false, target);
  }

  function chooseLanguage(locale: ContentLanguage, source?: Page) {
    if (locale === language || !mayDiscard()) return;
    setLanguage(locale);
    setTranslation(source);
    setResult(null);
    setEditing(null);
    setBlocks([]);
    setHistory(null);
    setMessage('');
    void load(undefined, false, collection, locale);
  }

  async function openDraft(id: string) {
    if (!mayDiscard()) return;
    setBusy(true);
    setError('');
    setMessage('');
    setTranslation(undefined);
    try {
      const response = await fetch(localePath(`${adminPath}/${id}`, language), { cache: 'no-store' });
      if (!response.ok) throw new Error();
      const { draft, csrf } = await response.json() as { draft: Omit<Draft, 'id'>; csrf: string };
      setEditing({ id, ...draft });
      setBlocks(draft.blocks.map(editableBlock));
      setResult((current) => current && { ...current, csrf });
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function reuseBlocks(source: string) {
    if (!source || busy) return;
    setBusy(true);
    setError('');
    setMessage('');
    try {
      const response = await fetch(localePath(`${adminPath}/${source}`, language), { cache: 'no-store' });
      if (!response.ok) throw new Error();
      const { draft } = await response.json() as { draft: Pick<Draft, 'blocks'> };
      if (draft.blocks.length === 0) {
        setError(copy.reuseBlocksEmpty);
      } else if (draft.blocks.length + blocks.length > maxBlocks) {
        setError(copy.reuseBlocksLimit);
      } else {
        edited.current = true;
        setBlocks(current => [...current, ...draft.blocks.map(editableBlock)]);
        setMessage(copy.reuseBlocksAdded);
      }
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
      const response = await fetch(localePath(`${adminPath}/${page.id}/revisions${query}`, language), { cache: 'no-store' });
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
    input: { slug: string; title: string; body: string; translationOf?: string; category?: string; tags?: string; blocks?: ContentBlock[]; seo?: SeoDraft } |
      { revision: string; title?: string; body?: string; source?: string; trashed?: boolean;
        category?: string; tags?: string; blocks?: ContentBlock[]; seo?: SeoDraft } |
      { slug: string; transfer: unknown },
    success: string,
    onSuccess?: () => void,
  ) {
    if (!result || busy) return;
    setBusy(true);
    setMessage('');
    setError('');
    try {
      // Pages, posts and SEO share a one-time mutation token. A visited view may hold an earlier token.
      const { csrf } = await fetchPages(collection, language, result.current, result.trashed);
      const response = await fetch(localePath(path, language), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': csrf },
        cache: 'no-store',
        body: JSON.stringify(input),
      });
      if (response.ok) {
        onSuccess?.();
        setMessage(success);
      } else if ('transfer' in input && response.status === 422) {
        setError(copy.pageTransferMedia);
      } else if ('transfer' in input && response.status === 400) {
        setError(copy.pageTransferInvalid);
      } else {
        setError(response.status === 409 && ('revision' in input) ? copy.pageDraftConflict :
          response.status === 409 && translation ? copy.contentTranslationConflict :
          response.status === 409 ? copy.pageSlugTaken : copy.pageSaveError);
      }
      setResult(await fetchPages(collection, language, undefined, result.trashed));
    } catch {
      setError(copy.pageLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function importDraft(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    const file = values.get('transfer');
    const slug = values.get('importSlug');
    if (!(file instanceof File) || file.size === 0 || file.size > 3 * 1024 * 1024 || typeof slug !== 'string') {
      setError(copy.pageTransferInvalid);
      return;
    }
    try {
      const transfer: unknown = JSON.parse(await file.text());
      await submit(`${adminPath}/import`, { slug, transfer }, copy.pageTransferImported, () => form.reset());
    } catch {
      setError(copy.pageTransferInvalid);
    }
  }

  async function exportDraft(page: Page) {
    setBusy(true);
    setError('');
    try {
      const response = await fetch(localePath(`${adminPath}/${page.id}/export`, language), { cache: 'no-store' });
      if (response.status === 422) {
        setError(copy.pageTransferMedia);
        return;
      }
      if (!response.ok) throw new Error();
      const url = URL.createObjectURL(await response.blob());
      const download = document.createElement('a');
      download.href = url;
      download.download = 'dusk-content.json';
      download.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
      setError(copy.pageTransferInvalid);
    } finally {
      setBusy(false);
    }
  }

  function changeTrash(page: Page, trashed: boolean) {
    if (trashed && !confirm(copy.confirmPageTrash)) return;
    void submit(`${adminPath}/${page.id}/trash`, { revision: page.revision, trashed },
      trashed ? copy.pageTrashed : copy.pageUntrashed, () => {
        if (editing?.id === page.id) { setEditing(null); setBlocks([]); }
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
    const category = values.get('category');
    const tags = values.get('tags');
    const metaTitle = values.get('metaTitle');
    const metaDescription = values.get('metaDescription');
    if (typeof metaTitle !== 'string' || typeof metaDescription !== 'string') return;
    const seo = { title: metaTitle, description: metaDescription, index: values.has('allowIndexing') };
    const terms = typeof category === 'string' && typeof tags === 'string' ? { category, tags } : {};
    const content = blocks.map(({ type, value }) => ({ type, value }));
    if (editing && typeof title === 'string' && typeof body === 'string') {
      void submit(`${adminPath}/${editing.id}`, { revision: editing.revision, title, body, blocks: content, seo, ...terms },
        copy.pageDraftSaved, () => { edited.current = false; form.reset(); setEditing(null); setBlocks([]); });
      return;
    }
    if (typeof slug === 'string' && typeof title === 'string' && typeof body === 'string') {
      void submit(adminPath, { slug, title, body, blocks: content, seo, ...terms, translationOf: translation?.id }, copy.pageDraftSaved, () => {
        setTranslation(undefined);
        edited.current = false;
        form.reset();
        setBlocks([]);
      });
    }
  }

  return (
    <section aria-labelledby={`${formId}-pages-title`} aria-busy={busy}
      className="mt-6 grid max-w-2xl gap-4 rounded-xl border border-line bg-surface p-6 has-[iframe]:max-w-none">
      <h2 id={`${formId}-pages-title`} className="text-xl font-semibold">{copy.publishing}</h2>
      {!fixedCollection && <div className="flex flex-wrap gap-2">
        <button type="button" className="control" disabled={busy} aria-pressed={collection === 'pages'}
          onClick={() => chooseCollection('pages')}>{copy.pages}</button>
        <button type="button" className="control" disabled={busy} aria-pressed={collection === 'posts'}
          onClick={() => chooseCollection('posts')}>{copy.posts}</button>
      </div>}
      <label className="grid gap-1">
        {copy.contentLanguage}
        <select className="control justify-self-start" value={language} disabled={busy}
          onChange={(event) => {
            const locale = event.target.value;
            if (locale === 'en' || locale === 'de') chooseLanguage(locale);
          }}>
          <option value="en" lang="en">English</option>
          <option value="de" lang="de">Deutsch</option>
        </select>
      </label>
      {error && <p role="alert">{error}</p>}
      {message && <p role="status">{message}</p>}
      {!result && <button className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{collection === 'pages' ? copy.managePages : copy.managePosts}</button>}
      {result && <>
        <button type="button" className="control justify-self-start" disabled={busy} onClick={() => {
          if (!mayDiscard()) return;
          setEditing(null);
          setBlocks([]);
          setHistory(null);
          setTranslation(undefined);
          void load(undefined, !result.trashed);
        }}>{result.trashed ? copy.activeContent : copy.pageTrash}</button>
        {!result.trashed && <form key={editing ? `${editing.id}:${editing.revision}` : translation?.id ?? 'new'} className="grid max-w-2xl gap-3"
          ref={draftForm} method="post" onInput={() => { edited.current = true; }}
          action={editing ? `${adminPath}/${editing.id}` : adminPath} onSubmit={create}>
          {translation && <p role="status">{copy.translatingContent} <strong>{translation.title}</strong></p>}
          <label className="grid gap-1">
            {copy.pageTitle}
            <input ref={editorTitle} className="control" required name="title" maxLength={200}
              defaultValue={editing?.title} />
          </label>
          {!editing && <label className="grid gap-1">
            {copy.pageSlug}
            <input className="control" required name="slug" maxLength={80}
              pattern="[a-z0-9]+(?:-[a-z0-9]+)*" aria-describedby={`${formId}-page-slug-help`} />
          </label>}
          {!editing && <p id={`${formId}-page-slug-help`} className="text-sm text-muted">{copy.pageSlugHint}</p>}
          {collection === 'posts' && <fieldset className="grid gap-2">
            <legend className="font-semibold">{copy.postClassification}</legend>
            <label className="grid gap-1">
              {copy.postCategory}
              <input className="control" name="category" maxLength={64} defaultValue={editing?.category}
                pattern="[a-z0-9]+(?:-[a-z0-9]+)*" aria-describedby={`${formId}-post-terms-help`} />
            </label>
            <label className="grid gap-1">
              {copy.postTags}
              <input className="control" name="tags" maxLength={527} defaultValue={editing?.tags.join(', ')}
                aria-describedby={`${formId}-post-terms-help`} />
            </label>
            <p id={`${formId}-post-terms-help`} className="text-sm text-muted">{copy.postTermsHint}</p>
          </fieldset>}
          <div className="grid gap-1">
            <label htmlFor={`${formId}-page-draft-body`}>{copy.pageBody}</label>
            <textarea id={`${formId}-page-draft-body`} className="control min-h-32" name="body" maxLength={8000}
              defaultValue={editing?.body} />
          </div>
          <details className="grid gap-3" open={focusSeo || undefined}>
            <summary>{copy.pageSearchSettings}</summary>
            <label className="grid gap-1">
              {copy.pageMetaTitle}
              <input className="control" name="metaTitle" maxLength={120} defaultValue={editing?.seo.title} />
            </label>
            <label className="grid gap-1">
              {copy.pageMetaDescription}
              <input className="control" name="metaDescription" maxLength={320} defaultValue={editing?.seo.description} />
            </label>
            <label className="flex items-start gap-2">
              <input type="checkbox" name="allowIndexing" defaultChecked={editing?.seo.index ?? true} />
              <span>{copy.pageAllowIndexing}</span>
            </label>
          </details>
          {result.pages.length > 0 && <label className="grid gap-1">
            {copy.reuseBlocks}
            <select className="control justify-self-start" value="" disabled={busy || blocks.length >= maxBlocks}
              onChange={(event) => void reuseBlocks(event.target.value)}>
              <option value="">{copy.reuseBlocksChoose}</option>
              {result.pages.map(page => <option key={page.id} value={page.id}>{page.title}</option>)}
            </select>
          </label>}
          <ContentBlocksEditor blocks={blocks} onChange={(next) => {
            edited.current = true;
            draftForm.current?.dispatchEvent(new Event('input', { bubbles: true }));
            setBlocks(next);
          }} disabled={busy} />
          <div className="flex flex-wrap gap-2">
            <button className="control" disabled={busy}>{copy.savePageDraft}</button>
            {translation && <button className="control" type="button" disabled={busy}
              onClick={() => { if (mayDiscard()) { setTranslation(undefined); setBlocks([]); } }}>{copy.cancelPageEdit}</button>}
            {editing && <button className="control" type="button" disabled={busy}
              onClick={() => { if (mayDiscard()) { setEditing(null); setBlocks([]); setError(''); } }}>{copy.cancelPageEdit}</button>}
          </div>
        </form>}
        {!result.trashed && <DraftPreview key={`live:${editing?.revision ?? translation?.id ?? 'new'}`}
          path={localePath(`${adminPath}/live-preview`, language)}
          live={{ form: draftForm, blocks, csrf: result.previewCsrf }} />}
        {!result.trashed && editing && <DraftPreview key={editing.revision}
          path={localePath(`${adminPath}/${editing.id}/preview`, language)} />}
        {!result.trashed && <details>
          <summary>{copy.pageTransferTitle}</summary>
          <form className="mt-3 grid gap-3" onSubmit={(event) => void importDraft(event)}>
            <p>{copy.pageTransferHelp}</p>
            <label className="grid gap-1">
              {copy.pageTransferFile}
              <input className="control w-full" type="file" name="transfer" accept=".json,application/json" required />
            </label>
            <label className="grid gap-1">
              {copy.pageTransferSlug}
              <input className="control" name="importSlug" required maxLength={80}
                pattern="[a-z0-9]+(?:-[a-z0-9]+)*" />
            </label>
            <button type="submit" className="control justify-self-start" disabled={busy}>{copy.pageTransferImport}</button>
          </form>
        </details>}
        {!result.trashed && fixedCollection === 'pages' && <WordPressAssessment key={language} locale={language}
          token={async () => (await fetchPages(collection, language, result.current, result.trashed)).csrf}
          onImported={() => { void load(undefined, false); }} />}
        {result.pages.length === 0 &&
          <p>{result.trashed ? copy.noTrashedContent : collection === 'pages' ? copy.noPages : copy.noPosts}</p>}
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
              <button className="control" type="button" disabled={busy}
                aria-label={`${copy.pageTransferExport} ${page.title}`}
                onClick={() => void exportDraft(page)}>{copy.pageTransferExport}</button>
              {!page.translated && <button className="control" type="button" disabled={busy}
                aria-label={`${copy.addContentTranslation} ${page.title}`}
                onClick={() => chooseLanguage(targetLanguage, page)}>{copy.addContentTranslation}</button>}
              {page.published && <a className="control" href={`${language === 'de' ? '/de' : ''}/${collection}/${encodeURIComponent(page.slug)}`}
                aria-label={`${copy.viewPage} ${page.title}`}>{copy.viewPage}</a>}
              {(!page.published || page.pending) && <button className="control" type="button" disabled={busy}
                aria-label={`${copy.publishPage} ${page.title}`}
                onClick={() => void submit(`${adminPath}/${page.id}/publish`, { revision: page.revision },
                  collection === 'pages' ? copy.pagePublished : copy.postPublished)}>{copy.publishPage}</button>}
              <button className="control" type="button" disabled={busy}
                aria-label={`${copy.trashPage} ${page.title}`}
                onClick={() => changeTrash(page, true)}>{copy.trashPage}</button>
            </div>}
          </li>)}
        </ul>
        {history && <section aria-labelledby={`${formId}-page-revisions-title`} className="grid gap-3 border-t border-line pt-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h3 id={`${formId}-page-revisions-title`} className="font-semibold">{copy.pageHistory} · {history.page.title}</h3>
            <button type="button" className="control" disabled={busy}
              onClick={() => setHistory(null)}>{copy.closePageHistory}</button>
          </div>
          <ul className="grid gap-2">
            {history.revisions.map((revision) => <li key={revision.id} className="grid gap-2 rounded-lg border border-line p-3">
              <strong className="wrap-anywhere">{revision.title}</strong>
              <time className="text-sm text-muted" dateTime={revision.createdAt}>
                {new Date(revision.createdAt).toLocaleString(adminLanguage)}
              </time>
              {revision.draft && <span>{copy.currentPageDraft}</span>}
              {revision.published && <span>{copy.currentPagePublication}</span>}
              {!revision.draft && <button type="button" className="control justify-self-start" disabled={busy}
                aria-label={`${copy.restorePageRevision} ${revision.title}`}
                onClick={() => {
                  if (confirm(copy.confirmPageRestore)) {
                    void submit(`${adminPath}/${history.page.id}/revisions`,
                      { revision: history.draft, source: revision.id }, copy.pageRevisionRestored, () => {
                        if (editing?.id === history.page.id) { setEditing(null); setBlocks([]); }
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
