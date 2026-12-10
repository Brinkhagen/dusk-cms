import { useEffect, useId, useState } from 'react';
import type { RefObject } from 'react';
import { copy } from './copy';
import type { ContentBlock } from './ContentBlocksEditor';

const widths = { phone: 'max-w-[390px]', tablet: 'max-w-[768px]', desktop: 'max-w-[1440px]' };
type Viewport = keyof typeof widths;

type LiveInput = { form: RefObject<HTMLFormElement | null>; blocks: readonly ContentBlock[]; csrf: string };

export function DraftPreview({ path, live }: { path: string; live?: LiveInput }) {
  const [open, setOpen] = useState(false);
  const [viewport, setViewport] = useState<Viewport>('desktop');
  const [html, setHtml] = useState<string>();
  const [failed, setFailed] = useState(false);
  const control = useId();
  const form = live?.form;
  const blocks = live?.blocks;
  const csrf = live?.csrf;

  useEffect(() => {
    const editor = form?.current;
    if (!open || !editor || !blocks || !csrf) return;
    let active: AbortController | undefined;
    let timer: number | undefined;
    const refresh = () => {
      active?.abort();
      window.clearTimeout(timer);
      timer = window.setTimeout(async () => {
        const request = new AbortController();
        active = request;
        const input = new FormData(editor);
        const title = String(input.get('title') ?? '').trim() || copy.previewUntitled;
        const body = String(input.get('body') ?? '');
        const complete = blocks.filter(({ type, value }) => {
          if (type !== 'link') return value.trim() !== '';
          const [label, destination] = value.split('\n');
          return Boolean(label?.trim() && destination?.trim());
        });
        try {
          const response = await fetch(path, {
            method: 'POST', cache: 'no-store', signal: request.signal,
            headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': csrf },
            body: JSON.stringify({ title, body, blocks: complete.map(({ type, value }) => ({ type, value })) }),
          });
          if (!response.ok) throw new Error();
          const next = await response.text();
          if (!request.signal.aborted) {
            setHtml(next);
            setFailed(false);
          }
        } catch {
          if (!request.signal.aborted) setFailed(true);
        }
      }, 350);
    };
    editor.addEventListener('input', refresh);
    refresh();
    return () => {
      editor.removeEventListener('input', refresh);
      window.clearTimeout(timer);
      active?.abort();
    };
  }, [open, form, blocks, csrf, path]);

  return <section className="grid gap-3">
    <button className="control justify-self-start" type="button" aria-expanded={open}
      onClick={() => setOpen(!open)}>{open ? copy.closeDraftPreview : live ? copy.openLivePreview : copy.openDraftPreview}</button>
    {open && <>
      <p className="text-sm text-muted">{live ? copy.livePreviewHelp : copy.draftPreviewHelp}</p>
      <div className="flex flex-wrap items-center gap-2">
        <label htmlFor={control}>{copy.previewViewport}</label>
        <select id={control} className="control" value={viewport} onChange={(event) => {
          const value = event.target.value;
          if (value === 'phone' || value === 'tablet' || value === 'desktop') setViewport(value);
        }}>
          <option value="desktop">{copy.previewDesktop}</option>
          <option value="tablet">{copy.previewTablet}</option>
          <option value="phone">{copy.previewPhone}</option>
        </select>
      </div>
      {failed && <p role="status" className="text-sm text-muted">{copy.livePreviewFailed}</p>}
      {(!live || html !== undefined) && <iframe title={live ? copy.liveDraftPreview : copy.savedDraftPreview}
        src={live ? undefined : path} srcDoc={live ? html : undefined} sandbox="allow-same-origin" referrerPolicy="no-referrer"
        className={`mx-auto h-[70vh] min-h-96 w-full rounded-lg border border-line bg-surface ${widths[viewport]}`} />}
    </>}
  </section>;
}
