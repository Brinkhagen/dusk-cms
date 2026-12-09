import { useState } from 'react';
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
};
type Measure = keyof typeof measures;
type Assessment = Record<Measure, number> & { reportVersion: 1; wxrVersion: string };

export function WordPressAssessment({ token, locale }: { token: () => Promise<string>; locale: 'en' | 'de' }) {
  const [report, setReport] = useState<Assessment>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function inspect(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const file = new FormData(form).get('export');
    setReport(undefined);
    setError('');
    if (!(file instanceof File) || file.size === 0 || file.size > 4 * 1024 * 1024) {
      setError(copy.wordpressInvalid);
      return;
    }
    setBusy(true);
    try {
      const csrf = await token();
      const response = await fetch('/admin/pages/wordpress-assessment?locale=' + locale, {
        method: 'POST', cache: 'no-store', body: file,
        headers: { 'Content-Type': 'application/xml', 'X-Dusk-CSRF': csrf },
      });
      if (response.status === 400) {
        setError(copy.wordpressInvalid);
      } else if (!response.ok) {
        setError(copy.wordpressFailed);
      } else {
        setReport(await response.json() as Assessment);
        form.reset();
      }
    } catch {
      setError(copy.wordpressFailed);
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
        <input className="control w-full" name="export" type="file" accept=".xml,application/xml,text/xml" disabled={busy} required />
      </label>
      <button className="control justify-self-start" disabled={busy}>{copy.wordpressInspect}</button>
    </form>
    {error && <p role="alert">{error}</p>}
    {report && <div className="mt-4 grid gap-3">
      <div role="status">
        <p className="font-semibold">{copy.wordpressReport}</p>
        <dl className="mt-2 grid gap-2">
          {(Object.keys(measures) as Measure[]).map((name) =>
            <div className="flex flex-wrap justify-between gap-2 border-b border-line pb-2" key={name}>
              <dt>{measures[name]}</dt><dd className="font-semibold">{report[name]}</dd>
            </div>)}
        </dl>
      </div>
      <a className="control justify-self-start" download="dusk-wordpress-assessment.json"
        href={'data:application/json,' + encodeURIComponent(JSON.stringify(report, null, 2))}>
        {copy.wordpressDownload}
      </a>
    </div>}
  </details>;
}
