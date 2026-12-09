import { AdminLanguagePicker } from './AdminLanguagePicker';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { copy } from './copy';
import brand from '../branding/logo.svg?no-inline';
import { applyPreference, parsePreference, preferences, readPreference, savePreference } from './appearance';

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
  const [preference, setPreference] = useState(readPreference);
  const [instant, setInstant] = useState(false);
  const [demo, setDemo] = useState(false);
  const initialSession = useRef<Promise<void> | null>(null);
  useEffect(() => {
    const request = new AbortController();
    initialSession.current = fetch('/admin/session', { cache: 'no-store', signal: request.signal })
      .then((response) => {
        if (response.ok && response.headers.get('X-Dusk-Demo-Instant') === 'available') setInstant(true);
        if (response.ok && response.headers.has('X-Dusk-Demo-Expires')) setDemo(true);
      })
      .catch(() => undefined);
    return () => request.abort();
  }, []);

  async function signInToDemo() {
    setBusy(true);
    setError(false);
    try {
      const response = await fetch('/demo/instant', { method: 'POST', cache: 'no-store' });
      if (response.status === 204) {
        location.replace('/admin');
        return;
      }
    } catch {
      // Manual authentication is still available.
    }
    setInstant(false);
    setError(true);
    setBusy(false);
  }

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
      await initialSession.current;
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
    <main className="auth-layout">
      <div className="auth-tools">
        {demo && <a className="control" href="/">{copy.viewWebsite}</a>}
        <AdminLanguagePicker />
        <label>
          <span className="sr-only">{copy.appearance}</span>
          <select className="control" value={preference} onChange={(event) => {
            const value = parsePreference(event.target.value);
            applyPreference(value);
            savePreference(value);
            setPreference(value);
          }}>
            {preferences.map((mode) => <option value={mode} key={mode}>{copy[mode]}</option>)}
          </select>
        </label>
      </div>
      <form method="post" action="/admin/session" aria-busy={busy}
        className="auth-form grid min-w-0 gap-4" onSubmit={(event) => void submit(event)}>
        <div className="mb-2 grid justify-items-center gap-2 text-center">
          <img src={brand} alt={copy.brand} width="48" height="48" className="mb-2 size-12" />
          <h1 className="text-2xl font-semibold tracking-tight">{copy.signIn}</h1>
          <p className="text-sm text-muted">{copy.signInHint}</p>
        </div>
        {instant && <button className="primary-control" type="button" disabled={busy}
          onClick={() => void signInToDemo()}>{copy.demoInstantLogin}</button>}
        <label className="grid gap-2 text-sm font-medium">
          {copy.email}
          <input className="control w-full" type="email" name="email" autoComplete="username" required maxLength={254} />
        </label>
        <label className="grid gap-2 text-sm font-medium">
          {copy.password}
          <input className="control w-full" type="password" name="password"
            autoComplete="current-password" required maxLength={1024} />
        </label>
        {error && <p role="alert" className="text-sm text-[var(--dusk-danger)]">{copy.signInFailed}</p>}
        <button className={instant ? 'control mt-1' : 'primary-control mt-1'} disabled={busy}>
          {busy ? copy.signingIn : copy.signIn}
        </button>
      </form>
    </main>
  );
}

export function SignOut({ canLeave = () => true, onSignedOut }: {
  canLeave?: () => boolean; onSignedOut?: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  async function submit() {
    if (!canLeave()) return;
    setBusy(true);
    try {
      if (await mutate('/admin/logout')) {
        onSignedOut?.();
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

export function ChangePassword({ canChange = () => true, onChanged }: {
  canChange?: (form: HTMLFormElement) => boolean; onChanged?: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    if (!canChange(form)) return;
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
      onChanged?.();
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
