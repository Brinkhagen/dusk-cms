import { useLayoutEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

const measures = {
  pages: copy.wordpressPages,
  posts: copy.wordpressPosts,
  attachments: copy.wordpressAttachments,
  skipped: copy.wordpressSkipped,
  unsupportedType: copy.wordpressUnsupportedType,
  unsupportedStatus: copy.wordpressUnsupportedStatus,
  protectedContent: copy.wordpressProtectedContent,
  layoutReview: copy.wordpressLayouts,
  draftsReady: copy.wordpressDraftsReady,
  manualReview: copy.wordpressManualReview,
};
type Measure = keyof typeof measures;
type Assessment = Record<Measure, number> & { reportVersion: 1; wxrVersion: string };
type ImportReport = Assessment & { imported: number; importedPages: number; importedPosts: number; locale: 'en' | 'de' };

export function WordPressAssessment({ token, locale, onImported }: {
  token: () => Promise<string>; locale: 'en' | 'de'; onImported: () => void;
}) {
  const [report, setReport] = useState<Assessment>();
  const [reviewedFile, setReviewedFile] = useState<File>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [completedImport, setCompletedImport] = useState<ImportReport>();
  const currentView = useRef(false);

  useLayoutEffect(() => {
    currentView.current = true;
    return () => { currentView.current = false; };
  }, []);

  async function send(action: 'assessment' | 'import', file: File) {
    const csrf = await token();
    return fetch('/admin/pages/wordpress-' + action + '?locale=' + locale, {
      method: 'POST', cache: 'no-store', body: file,
      headers: { 'Content-Type': 'application/xml', 'X-Dusk-CSRF': csrf },
    });
  }

  async function inspect(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const file = new FormData(form).get('export');
    setReport(undefined);
    setReviewedFile(undefined);
    setError('');
    setCompletedImport(undefined);
    if (!(file instanceof File) || file.size === 0 || file.size > 4 * 1024 * 1024) {
      setError(copy.wordpressInvalid);
      return;
    }
    setBusy(true);
    try {
      const response = await send('assessment', file);
      if (response.status === 400) {
        setError(copy.wordpressInvalid);
      } else if (!response.ok) {
        setError(copy.wordpressFailed);
      } else {
        setReport(await response.json() as Assessment);
        setReviewedFile(file);
      }
    } catch {
      setError(copy.wordpressFailed);
    } finally {
      setBusy(false);
    }
  }

  async function importDrafts() {
    if (!reviewedFile || busy) return;
    setBusy(true);
    setError('');
    setCompletedImport(undefined);
    try {
      const response = await send('import', reviewedFile);
      if (response.status === 201) {
        const completed = await response.json() as ImportReport;
        if (!currentView.current) return;
        setReviewedFile(undefined);
        setCompletedImport(completed);
        onImported();
      } else if (response.status === 409) {
        const result = await response.json() as { error?: string };
        if (result.error === 'slug_conflict') {
          setError(copy.wordpressConflict);
        } else {
          setReviewedFile(undefined);
          setError(copy.wordpressReviewAgain);
        }
      } else {
        setError(copy.wordpressImportFailed);
      }
    } catch {
      setError(copy.wordpressImportFailed);
    } finally {
      setBusy(false);
    }
  }

  return <details>
    <summary>{copy.wordpressAssessment}</summary>
    <form className="mt-3 grid gap-3" onSubmit={(event) => void inspect(event)}>
      <p>{copy.wordpressHelp}</p>
      <label className="grid gap-1">
        {copy.wordpressFile}
        <input className="control w-full" name="export" type="file" accept=".xml,application/xml,text/xml" disabled={busy}
          onChange={() => { setReport(undefined); setReviewedFile(undefined); setCompletedImport(undefined); setError(''); }} required />
      </label>
      <button className="control justify-self-start" disabled={busy}>{copy.wordpressInspect}</button>
    </form>
    {error && <p role="alert">{error}</p>}
    {completedImport && <div className="mt-4 grid gap-2">
      <p role="status">{copy.wordpressImported.replace('{count}', String(completedImport.imported))}</p>
      <a className="control justify-self-start" download="dusk-wordpress-import.json"
        href={'data:application/json,' + encodeURIComponent(JSON.stringify(completedImport, null, 2))}>
        {copy.wordpressImportDownload}
      </a>
    </div>}
    {report && <div className="mt-4 grid gap-3">
      <div role="status">
        <p className="font-semibold">{copy.wordpressReport}</p>
        <dl className="mt-2 grid gap-2">
          {(Object.keys(measures) as Measure[]).map((name) =>
            <div className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-2 border-b border-line pb-2" key={name}>
              <dt>{measures[name]}</dt><dd className="font-semibold tabular-nums">{report[name]}</dd>
            </div>)}
        </dl>
      </div>
      <a className="control justify-self-start" download="dusk-wordpress-assessment.json"
        href={'data:application/json,' + encodeURIComponent(JSON.stringify(report, null, 2))}>
        {copy.wordpressDownload}
      </a>
      {report.draftsReady > 100 && <p>{copy.wordpressBatchLimit}</p>}
      {reviewedFile && report.draftsReady > 0 && report.draftsReady <= 100 && <>
        <p>{copy.wordpressImportHelp}</p>
        <button type="button" className="primary-control justify-self-start" disabled={busy}
          onClick={() => void importDrafts()}>{copy.wordpressImport}</button>
      </>}
    </div>}
  </details>;
}
