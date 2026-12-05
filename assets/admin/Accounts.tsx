import { useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

type Account = { id: string; email: string; enabled: number | string };
type AccountPage = { accounts: Account[]; next: string | null; csrf: string };

async function loadAccounts(after?: string): Promise<AccountPage | null> {
  const query = after ? `?after=${encodeURIComponent(after)}` : '';
  const response = await fetch(`/admin/accounts${query}`, { cache: 'no-store' });
  if (response.status === 403) return null;
  if (!response.ok) throw new Error();
  return await response.json() as AccountPage;
}

export function Accounts() {
  const [page, setPage] = useState<AccountPage | null>(null);
  const [opened, setOpened] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  const [message, setMessage] = useState('');

  async function load(after?: string) {
    setBusy(true);
    setError(false);
    try {
      setPage(await loadAccounts(after));
      setOpened(true);
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  async function mutate(input: { email: string; password: string } | { id: string }, form?: HTMLFormElement) {
    if (!page) return;
    setBusy(true);
    setError(false);
    setMessage('');
    try {
      const response = await fetch('/admin/accounts', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Dusk-CSRF': page.csrf },
        cache: 'no-store',
        body: JSON.stringify(input),
      });
      setPage(await loadAccounts());
      if (!response.ok) throw new Error();
      form?.reset();
      setMessage('id' in input ? copy.accountDisabled : copy.accountCreated);
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const email = data.get('email');
    const password = data.get('password');
    if (typeof email === 'string' && typeof password === 'string') void mutate({ email, password }, form);
  }

  return (
    <section aria-labelledby="accounts-title" aria-busy={busy} className="mt-6 grid max-w-2xl gap-4 rounded-xl border border-line bg-surface p-6">
      <h2 id="accounts-title" className="text-xl font-semibold">{copy.accounts}</h2>
      {error && <p role="alert">{copy.accountError}</p>}
      <p role="status">{message}</p>
      {!opened && <button className="control justify-self-start" disabled={busy} onClick={() => void load()}>{copy.loadAccounts}</button>}
      {opened && !page && <p>{copy.accountsRestricted}</p>}
      {page && <>
        <form className="grid gap-3" method="post" action="/admin/accounts" onSubmit={create}>
          <label className="grid gap-1">
            {copy.email}
            <input className="control" name="email" type="email" required maxLength={254} autoComplete="off" />
          </label>
          <label className="grid gap-1">
            {copy.password}
            <input className="control" name="password" type="password" required minLength={12}
              maxLength={1024} autoComplete="new-password" />
          </label>
          <button className="control justify-self-start" disabled={busy}>{copy.createAdministrator}</button>
        </form>
        {page.accounts.length === 0 && <p>{copy.noAdministrators}</p>}
        <ul className="grid gap-2">
          {page.accounts.map((account) => <li key={account.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2">
            <span className="min-w-0 wrap-anywhere">{account.email}</span>
            {Number(account.enabled) === 1
              ? <button className="control" type="button" disabled={busy}
                aria-label={`${copy.disableAccount} ${account.email}`}
                onClick={() => { if (confirm(copy.confirmDisableAccount)) void mutate({ id: account.id }); }}>
                {copy.disableAccount}
              </button>
              : <span>{copy.accountDisabledLabel}</span>}
          </li>)}
        </ul>
        <div className="flex flex-wrap gap-2">
          <button type="button" className="control" disabled={busy} onClick={() => void load()}>{copy.firstAccounts}</button>
          {page.next && <button type="button" className="control" disabled={busy}
            onClick={() => void load(page.next ?? undefined)}>{copy.moreAccounts}</button>}
        </div>
      </>}
    </section>
  );
}
