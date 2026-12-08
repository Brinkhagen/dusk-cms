import { useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';

type Backup = { id: string; created: string; bytes: number; recovery: boolean };
type Inventory = {
  backups: Backup[]; retention: number; maxUpload: number; csrf: string;
  schedule: { interval: 0 | 24 | 168; last: number; failed: boolean };
};
type Verification = { id: string; records: number; files: number };
type Credentials = { action: 'key' | 'restore'; id?: string };

const endpoint = '/admin/backups';
const date = new Intl.DateTimeFormat(adminLanguage, { dateStyle: 'medium', timeStyle: 'short' });
const size = new Intl.NumberFormat(adminLanguage, { style: 'unit', unit: 'megabyte', maximumFractionDigits: 2 });

function download(blob: Blob, name: string) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function Backups() {
  const [inventory, setInventory] = useState<Inventory | null>();
  const [verified, setVerified] = useState<Verification>();
  const [credentials, setCredentials] = useState<Credentials>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [status, setStatus] = useState('');

  async function load() {
    const response = await fetch(endpoint, { cache: 'no-store' });
    if (response.status === 403) {
      setInventory(null);
      return;
    }
    if (!response.ok) throw new Error(copy.backupsFailed);
    setInventory(await response.json() as Inventory);
  }

  async function operation(work: () => Promise<void>) {
    setBusy(true);
    setError('');
    setStatus('');
    try {
      await work();
    } catch (failure) {
      setError(failure instanceof Error && failure.message === copy.backupsBusy ? copy.backupsBusy : copy.backupsFailed);
    } finally {
      setBusy(false);
    }
  }

  async function mutate(data: Record<string, string | number> | File): Promise<Response> {
    if (!inventory) throw new Error();
    const file = data instanceof File;
    const response = await fetch(file ? `${endpoint}/upload` : endpoint, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': file ? 'application/octet-stream' : 'application/json', 'X-Dusk-CSRF': inventory.csrf },
      body: file ? data : JSON.stringify(data),
    });
    await load();
    if (!response.ok) throw new Error(response.status === 409 ? copy.backupsBusy : copy.backupsFailed);
    return response;
  }

  return (
    <section aria-labelledby="backups-title" aria-busy={busy}
      className="mt-6 grid max-w-3xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="backups-title" className="text-xl font-semibold">{copy.backupsTitle}</h2>
      {error && <p role="alert">{error}</p>}
      {status && <p role="status">{status}</p>}
      {inventory === undefined && <button className="control justify-self-start" type="button" disabled={busy}
        onClick={() => void operation(load)}>{copy.backupsOpen}</button>}
      {inventory === null && <p>{copy.backupsOwner}</p>}
      {inventory && <>
        <p>{copy.backupsScope}</p>
        <div className="flex flex-wrap gap-2">
          <button type="button" className="control" disabled={busy} onClick={() => void operation(async () => {
            await mutate({ action: 'create' });
            setStatus(copy.backupsCreated);
          })}>{copy.backupsCreate}</button>
          <button type="button" className="control" disabled={busy}
            onClick={() => setCredentials({ action: 'key' })}>{copy.backupsRecoveryKey}</button>
        </div>
        <label className="grid gap-1">
          {copy.backupsUpload}
          <input type="file" className="control w-full" accept=".dusk,application/octet-stream" disabled={busy}
            onChange={(event) => {
              const file = event.currentTarget.files?.[0];
              event.currentTarget.value = '';
              if (file) void operation(async () => {
                if (file.size === 0 || file.size > inventory.maxUpload) throw new Error();
                await mutate(file);
                setStatus(copy.backupsImported);
              });
            }} />
        </label>
        <details>
          <summary>{copy.backupsPortable}</summary>
          <form className="mt-3 grid gap-2" onSubmit={(event) => {
            event.preventDefault();
            const form = event.currentTarget;
            const formData = new FormData(form);
            const archive = formData.get('archive');
            const key = formData.get('key');
            form.reset();
            void operation(async () => {
              if (!(archive instanceof File) || archive.size > inventory.maxUpload
                || !(key instanceof File) || key.size !== 32) throw new Error();
              const response = await fetch(`${endpoint}/recover`, {
                method: 'POST', cache: 'no-store', headers: { 'X-Dusk-CSRF': inventory.csrf }, body: formData,
              });
              await load();
              if (!response.ok) throw new Error(response.status === 409 ? copy.backupsBusy : copy.backupsFailed);
              setStatus(copy.backupsImported);
            });
          }}>
            <p>{copy.backupsPortableHelp}</p>
            <label className="grid gap-1">{copy.backupsUpload}
              <input className="control w-full" type="file" name="archive" accept=".dusk" required disabled={busy} />
            </label>
            <label className="grid gap-1">{copy.backupsKeyFile}
              <input className="control w-full" type="file" name="key" accept=".key" required disabled={busy} />
            </label>
            <button type="submit" className="control justify-self-start" disabled={busy}>{copy.backupsPrepare}</button>
          </form>
        </details>
        {inventory.backups.length === 0 && <p>{copy.backupsEmpty}</p>}
        <ul className="divide-y divide-line">
          {inventory.backups.map((item) => {
            const created = date.format(new Date(item.created));
            const reference = item.id.slice(-6);
            return <li key={item.id} className="grid gap-2 py-3">
              <p>{item.recovery ? copy.backupsRecoveryPoint : copy.backupsSnapshot} · <time dateTime={item.created}>{created}</time>
                {' · '}{size.format(item.bytes / 1_000_000)}{' · '}<code>{reference}</code></p>
              <div className="flex flex-wrap gap-2">
                <a className="control" href={`${endpoint}/${item.id}`} aria-label={`${copy.backupsDownload} ${created} ${reference}`}>
                  {copy.backupsDownload}
                </a>
                <button type="button" className="control" disabled={busy} onClick={() => void operation(async () => {
                  const response = await mutate({ action: 'verify', id: item.id });
                  setVerified({ id: item.id, ...await response.json() as Omit<Verification, 'id'> });
                  setCredentials(undefined);
                })}>{copy.backupsVerify}</button>
                <button type="button" className="control" disabled={busy} onClick={() => {
                  if (!window.confirm(copy.backupsDeleteConfirm)) return;
                  void operation(async () => {
                    await mutate({ action: 'delete', id: item.id });
                    setVerified(undefined);
                    setCredentials(undefined);
                    setStatus(copy.backupsDeleted);
                  });
                }}>{copy.backupsDelete}</button>
              </div>
              {verified?.id === item.id && <div className="grid gap-2">
                <p role="status">{copy.backupsVerified.replace('{records}', String(verified.records))
                  .replace('{files}', String(verified.files))}</p>
                <button type="button" className="control justify-self-start" disabled={busy}
                  onClick={() => setCredentials({ action: 'restore', id: item.id })}>{copy.backupsRestore}</button>
              </div>}
            </li>;
          })}
        </ul>
        {credentials && <form className="grid gap-3 rounded-lg border border-line p-4"
          aria-label={credentials.action === 'restore' ? copy.backupsRestore : copy.backupsRecoveryKey} onSubmit={(event) => {
          event.preventDefault();
          const form = event.currentTarget;
          const values = new FormData(form);
          const email = values.get('email');
          const password = values.get('password');
          form.reset();
          if (typeof email !== 'string' || typeof password !== 'string') return;
          if (credentials.action === 'restore' && !window.confirm(copy.backupsRestoreConfirm)) return;
          void operation(async () => {
            const response = await mutate({
              action: credentials.action, email, password, ...(credentials.id ? { id: credentials.id } : {}),
            });
            if (credentials.action === 'key') {
              download(await response.blob(), 'dusk-restore.key');
              setStatus(copy.backupsKeyDownloaded);
            } else {
              setStatus(copy.backupsRestored);
              setVerified(undefined);
            }
            setCredentials(undefined);
          });
        }}>
          <p>{credentials.action === 'restore' ? copy.backupsRestoreConfirm : copy.backupsKeyHelp}</p>
          <label className="grid gap-1">{copy.email}<input className="control" type="email" name="email"
            autoComplete="username" required maxLength={254} /></label>
          <label className="grid gap-1">{copy.currentPassword}<input className="control" type="password" name="password"
            autoComplete="current-password" required maxLength={1024} /></label>
          <div className="flex flex-wrap gap-2">
            <button type="submit" className="control" disabled={busy}>
              {credentials.action === 'restore' ? copy.backupsRestore : copy.backupsRecoveryKey}
            </button>
            <button type="button" className="control" disabled={busy}
              onClick={() => setCredentials(undefined)}>{copy.cancelPageEdit}</button>
          </div>
        </form>}
        <details>
          <summary>{copy.backupsOptions}</summary>
          <form className="mt-3 flex flex-wrap items-end gap-2" key={inventory.retention} onSubmit={(event) => {
            event.preventDefault();
            const count = Number(new FormData(event.currentTarget).get('count'));
            void operation(async () => {
              await mutate({ action: 'retention', count });
              setStatus(copy.backupsOptionsSaved);
            });
          }}>
            <label className="grid gap-1">{copy.backupsRetention}<input className="control" name="count" type="number"
              min={1} max={8} required defaultValue={inventory.retention} /></label>
            <button type="submit" disabled={busy} className="control">{copy.backupsSaveRetention}</button>
          </form>
          <form className="mt-3 grid gap-2" key={inventory.schedule.interval} onSubmit={(event) => {
            event.preventDefault();
            const interval = Number(new FormData(event.currentTarget).get('interval'));
            void operation(async () => {
              const response = await mutate({ action: 'schedule', interval });
              const result = await response.json() as { token: string | null };
              if (result.token) {
                download(new Blob([JSON.stringify({
                  url: new URL('/jobs/site-backup', window.location.origin).href,
                  method: 'POST',
                  headers: { Authorization: `Bearer ${result.token}` },
                }, null, 2)], { type: 'application/json' }), 'dusk-backup-schedule.json');
              }
              setStatus(result.token ? copy.backupsScheduleDownloaded : copy.backupsOptionsSaved);
            });
          }}>
            <label className="grid gap-1">{copy.backupsSchedule}
              <select className="control w-fit" name="interval" defaultValue={inventory.schedule.interval}>
                <option value="0">{copy.backupsOff}</option>
                <option value="24">{copy.backupsDaily}</option>
                <option value="168">{copy.backupsWeekly}</option>
              </select>
            </label>
            <p>{copy.backupsScheduleHelp}</p>
            {inventory.schedule.last > 0 && <p role={inventory.schedule.failed ? 'alert' : 'status'}>
              {(inventory.schedule.failed ? copy.backupsScheduleFailed : copy.backupsScheduleSucceeded)
                .replace('{date}', date.format(new Date(inventory.schedule.last * 1000)))}
            </p>}
            <button type="submit" disabled={busy} className="control justify-self-start">
              {copy.backupsSaveSchedule}
            </button>
          </form>
        </details>
      </>}
    </section>
  );
}
