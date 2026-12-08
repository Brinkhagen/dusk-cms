import { AdminLanguagePicker } from './AdminLanguagePicker';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';

async function mutate(endpoint: string, credentials?: { email: string; password: string }) {
  const session = await fetch('/admin/session', { cache: 'no-store' });
  if (!session.ok) return false;
  const state: unknown = await session.json();
  if (typeof state !== 'object' || state === null || !('csrf' in state) || typeof state.csrf !== 'string') {
    return false;
  }
  const response = await fetch(endpoint, {
    method: 'POST',
    headers: {
      'X-Dusk-CSRF': state.csrf,
      ...(credentials ? { 'Content-Type': 'application/json' } : {}),
    },
    body: credentials ? JSON.stringify(credentials) : undefined,
    cache: 'no-store',
  });

  return response.status === 204;
}

export function SignIn() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    const email = values.get('email');
    const password = values.get('password');
    if (typeof email !== 'string' || typeof password !== 'string') return;

    setBusy(true);
    setError(false);
    try {
      if (await mutate('/admin/session', { email, password })) {
        location.replace('/admin');
        return;
      }
    } catch {
      // Show the same message for authentication and transport failures.
    }
    form.reset();
    setError(true);
    setBusy(false);
  }

  return (
    <main className="mx-auto grid min-h-dvh max-w-md content-center gap-6 px-4 py-8">
      <div className="flex items-center gap-3">
        <span className="brand-mark" aria-hidden="true">D</span>
        <span className="font-bold">{copy.brand}</span>
      </div>
      <form method="post" action="/admin/session" className="grid gap-4 rounded-xl border border-line bg-surface p-6" onSubmit={(event) => void submit(event)}>
        <h1 className="text-2xl font-semibold">{copy.signIn}</h1>
        <label className="grid gap-2">
          {copy.email}
          <input className="control w-full" type="email" name="email" autoComplete="username" required maxLength={254} />
        </label>
        <label className="grid gap-2">
          {copy.password}
          <input className="control w-full" type="password" name="password"
            autoComplete="current-password" required maxLength={1024} />
        </label>
        {error && <p role="alert">{copy.signInFailed}</p>}
        <button className="control" disabled={busy}>{copy.signIn}</button>
      </form>
      <AdminLanguagePicker />
    </main>
  );
}

export function SignOut() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  async function submit() {
    setBusy(true);
    try {
      if (await mutate('/admin/logout')) {
        location.replace('/admin/login');
        return;
      }
    } catch {
      // The session remains active until the server confirms logout.
    }
    setError(true);
    setBusy(false);
  }

  return (
    <div>
      <button type="button" className="control" disabled={busy} onClick={() => void submit()}>{copy.signOut}</button>
      {error && <p role="alert">{copy.signOutFailed}</p>}
    </div>
  );
}

export function ChangePassword() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const current = data.get('current_password');
    const password = data.get('password');
    if (typeof current !== 'string' || typeof password !== 'string') return;

    setBusy(true);
    setError(false);
    try {
      const session = await fetch('/admin/password', { cache: 'no-store' });
      if (!session.ok) throw new Error();
      const challenge: unknown = await session.json();
      if (typeof challenge !== 'object' || challenge === null || !('csrf' in challenge) || typeof challenge.csrf !== 'string') {
        throw new Error();
      }
      const result = await fetch('/admin/password', {
        method: 'POST',
        headers: { 'X-Dusk-CSRF': challenge.csrf, 'Content-Type': 'application/json' },
        body: JSON.stringify({ current_password: current, password }),
      });
      if (result.status !== 204) throw new Error();
      location.replace('/admin/login');
    } catch {
      form.reset();
      setError(true);
      setBusy(false);
    }
  }

  return (
    <details className="mt-6 max-w-2xl rounded-xl border border-line bg-surface p-6">
      <summary className="cursor-pointer font-semibold">{copy.changePassword}</summary>
      <form className="mt-4 grid gap-3" action="/admin/password" method="post" onSubmit={(event) => void submit(event)}>
        <label className="grid gap-1">
          {copy.currentPassword}
          <input className="control" type="password" name="current_password"
            autoComplete="current-password" required maxLength={1024} />
        </label>
        <label className="grid gap-1">
          {copy.newPassword}
          <input className="control" type="password" name="password" autoComplete="new-password"
            required minLength={12} maxLength={1024} />
        </label>
        {error && <p role="alert">{copy.passwordChangeFailed}</p>}
        <button className="control justify-self-start" disabled={busy}>{copy.savePassword}</button>
      </form>
    </details>
  );
}
