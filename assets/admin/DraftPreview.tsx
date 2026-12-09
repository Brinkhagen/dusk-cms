import { useId, useState } from 'react';
import { copy } from './copy';

const widths = { phone: 'max-w-[390px]', tablet: 'max-w-[768px]', desktop: 'max-w-[1440px]' };
type Viewport = keyof typeof widths;

export function DraftPreview({ path }: { path: string }) {
  const [open, setOpen] = useState(false);
  const [viewport, setViewport] = useState<Viewport>('desktop');
  const control = useId();

  return <section className="grid gap-3">
    <button className="control justify-self-start" type="button" aria-expanded={open}
      onClick={() => setOpen(!open)}>{open ? copy.closeDraftPreview : copy.openDraftPreview}</button>
    {open && <>
      <p className="text-sm text-muted">{copy.draftPreviewHelp}</p>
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
      <iframe title={copy.savedDraftPreview} src={path} sandbox="allow-same-origin"
        className={`mx-auto h-[70vh] min-h-96 w-full rounded-lg border border-line bg-surface ${widths[viewport]}`} />
    </>}
  </section>;
}
