import { useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

type Asset = { id: string; width: number; height: number; alt: string };
type Result = { media: Asset[]; csrf: string; before: string | null; current?: string };

async function getMedia(before?: string): Promise<Result> {
  const query = before ? `?before=${encodeURIComponent(before)}` : '';
  const response = await fetch(`/admin/media${query}`, { cache: 'no-store' });
  if (!response.ok) throw new Error();
  return { ...await response.json() as Result, current: before };
}

export function MediaLibrary() {
  const [result, setResult] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  async function load(before?: string) {
    setBusy(true);
    setError('');
    try {
      setResult(await getMedia(before));
    } catch {
      setError(copy.mediaLoadError);
    } finally {
      setBusy(false);
    }
  }

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!result || busy) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const file = data.get('image');
    setMessage('');
    if (!(file instanceof File) || file.size < 1 || file.size > 2_097_152) {
      setError(copy.mediaInvalid);
      return;
    }
    setBusy(true);
    setError('');
    try {
      const request = await fetch('/admin/media', {
        method: 'POST',
        headers: { 'X-Dusk-CSRF': result.csrf },
        cache: 'no-store',
        body: data,
      });
      if (request.ok) {
        form.reset();
        setMessage(copy.mediaUploaded);
      } else {
        setError(request.status === 400 ? copy.mediaInvalid : copy.mediaUploadError);
      }
      setResult(await getMedia());
    } catch {
      setError(copy.mediaUploadError);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="media-library-title" aria-busy={busy}
      className="mt-6 grid max-w-2xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="media-library-title" className="text-xl font-semibold">{copy.mediaLibrary}</h2>
      {error && <p role="alert">{error}</p>}
      {message && <p role="status">{message}</p>}
      {!result && <button type="button" className="control justify-self-start" disabled={busy}
        onClick={() => void load()}>{copy.openMediaLibrary}</button>}
      {result && <>
        <form className="grid gap-3" method="post" action="/admin/media" encType="multipart/form-data" onSubmit={(event) => void upload(event)}>
          <label className="grid gap-1">
            {copy.mediaImage}
            <input className="control w-full" name="image" type="file" required
              accept="image/jpeg,image/png,image/webp" aria-describedby="media-format-help" />
          </label>
          <p id="media-format-help" className="text-sm text-muted">{copy.mediaFormats}</p>
          <label className="grid gap-1">
            {copy.mediaAlt}
            <input className="control" name="alt" maxLength={200} />
          </label>
          <button className="control justify-self-start" disabled={busy}>{copy.uploadMedia}</button>
        </form>
        {result.media.length === 0 && <p>{copy.noMedia}</p>}
        <ul className="grid gap-3 sm:grid-cols-2">
          {result.media.map((asset) => <li key={asset.id} className="grid gap-2 rounded-lg border border-line p-3">
            <img className="h-28 w-full object-contain" src={`/admin/media/${asset.id}`}
              alt={asset.alt} loading="lazy" decoding="async" />
            <span className="text-sm text-muted">{asset.width} × {asset.height}</span>
          </li>)}
        </ul>
        <div className="flex flex-wrap gap-2">
          {(result.current || error) && <button type="button" className="control" disabled={busy}
            onClick={() => void load()}>{copy.newestMedia}</button>}
          {result.before && <button type="button" className="control" disabled={busy}
            onClick={() => void load(result.before ?? undefined)}>{copy.olderMedia}</button>}
        </div>
      </>}
    </section>
  );
}
