import { AdminLanguagePicker } from './AdminLanguagePicker';
import { Accounts } from './Accounts';
import { ActiveSessions } from './ActiveSessions';
import { Backups } from './Backups';
import { ExtensionPackages } from './ExtensionPackages';
import { MediaLibrary } from './MediaLibrary';
import { Pages } from './Pages';
import { PerformanceSettings } from './PerformanceSettings';
import { ReadingTimeSettings } from './ReadingTimeSettings';
import { SecurityActivity } from './SecurityActivity';
import { SecurityStatus } from './SecurityStatus';
import { SiteIdentity } from './SiteIdentity';
import { StandardThemes } from './StandardThemes';
import { SiteNavigation } from './SiteNavigation';
import { ReviewedPhpSettings } from './ReviewedPhpSettings';
import { TrustedReferenceSettings } from './TrustedReferenceSettings';
import { ChangePassword, SignOut } from './access';
import { useEffect, useRef, useState } from 'react';
import { applyPreference, parsePreference, preferences, savePreference } from './appearance';
import type { Preference } from './appearance';
import { copy } from './copy';

function Navigation({ onNavigate, compact = false }: { onNavigate?: () => void; compact?: boolean }) {
  return (
    <nav aria-label={copy.navigation}>
      <a
        aria-current="location"
        className="flex min-h-11 items-center gap-3 rounded-lg bg-raised px-3 text-sm font-semibold text-action"
        href="#overview"
        onClick={onNavigate}
      >
        <span aria-hidden="true" className="grid size-4 shrink-0 grid-cols-2 gap-0.5">
          {preferences.map((preference) => <span key={preference} className="rounded-xs bg-current" />)}
          <span className="rounded-xs bg-current opacity-50" />
        </span>
        <span className={compact ? 'sr-only' : undefined}>{copy.overview}</span>
      </a>
    </nav>
  );
}

export function App({ initialPreference }: { initialPreference: Preference }) {
  const [preference, setPreference] = useState(initialPreference);
  const [compact, setCompact] = useState(false);
  const drawer = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    const desktop = matchMedia('(min-width: 64rem)');
    const closeOnDesktop = (event: MediaQueryListEvent) => {
      if (event.matches && drawer.current?.open) {
        drawer.current.close();
        document.getElementById('overview')?.focus();
      }
    };
    desktop.addEventListener('change', closeOnDesktop);
    return () => desktop.removeEventListener('change', closeOnDesktop);
  }, []);

  function changeAppearance(value: string) {
    const next = parsePreference(value);
    applyPreference(next);
    savePreference(next);
    setPreference(next);
  }

  return (
    <div className="min-h-dvh bg-canvas text-ink">
      <a href="#overview" className="skip-link">{copy.skip}</a>
      <div className="grid min-h-dvh lg:grid-cols-[auto_minmax(0,1fr)]">
        <aside className={`hidden border-e border-line bg-surface p-3 lg:block ${compact ? 'w-18' : 'w-62'}`}>
          <div className="mb-9 flex min-h-11 items-center gap-2 px-2">
            <span aria-hidden="true" className="brand-mark">D</span>
            <span className={compact ? 'sr-only' : 'font-bold tracking-tight'}>{copy.brand}</span>
          </div>
          <Navigation compact={compact} />
          <button type="button" className="control mt-6 w-full" aria-label={compact ? copy.expand : copy.collapse}
            onClick={() => setCompact(!compact)}>
            <span aria-hidden="true">{compact ? '»' : '«'}</span>
            {!compact && <span>{copy.collapse}</span>}
          </button>
        </aside>

        <div className="min-w-0">
          <header className="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-surface px-4 py-3 sm:px-8">
            <div className="flex items-center gap-3">
              <button type="button" className="control lg:hidden" aria-label={copy.openNavigation}
                onClick={() => drawer.current?.showModal()}>
                <span aria-hidden="true">☰</span>
              </button>
              <span className="text-sm font-semibold">{copy.administration}</span>
            </div>
            {location.pathname === '/admin' && <SignOut />}
            <AdminLanguagePicker />
            <label className="flex items-center gap-2 text-sm text-muted">
              {copy.appearance}
              <select className="control" value={preference} onChange={(event) => changeAppearance(event.target.value)}>
                {preferences.map((mode) => <option value={mode} key={mode}>{copy[mode]}</option>)}
              </select>
            </label>
          </header>

          <main id="overview" tabIndex={-1} className="mx-auto max-w-6xl px-4 py-8 sm:px-8 sm:py-12">
            <h1 className="mb-6 text-3xl font-semibold tracking-tight">{copy.overview}</h1>
            {location.pathname === '/admin' && <Pages />}
            {location.pathname === '/admin' && <MediaLibrary />}
            {location.pathname === '/admin' && <SiteNavigation />}
            {location.pathname === '/admin' && <SiteIdentity />}
            {location.pathname === '/admin' && <StandardThemes />}
            {location.pathname === '/admin' && <ReadingTimeSettings />}
            {location.pathname === '/admin' && <ExtensionPackages />}
            {location.pathname === '/admin' && <TrustedReferenceSettings />}
            {location.pathname === '/admin' && <ReviewedPhpSettings />}
            {location.pathname === '/admin' && <SecurityStatus />}
            {location.pathname === '/admin' && <PerformanceSettings />}
            {location.pathname === '/admin' && <SecurityActivity />}
            {location.pathname === '/admin' && <Accounts />}
            {location.pathname === '/admin' && <ActiveSessions />}
            {location.pathname === '/admin' && <Backups />}
            {location.pathname === '/admin' && <ChangePassword />}
          </main>
        </div>
      </div>

      <dialog ref={drawer} aria-labelledby="drawer-title"
        className="m-0 me-auto h-dvh max-h-dvh w-72 max-w-full border-e border-line bg-surface p-4 text-ink backdrop:bg-black/50 lg:hidden">
        <div className="mb-8 flex items-center justify-between gap-3">
          <h2 id="drawer-title" className="font-semibold">{copy.navigation}</h2>
          <button type="button" className="control" aria-label={copy.closeNavigation} onClick={() => drawer.current?.close()}>
            <span aria-hidden="true">×</span>
          </button>
        </div>
        <Navigation onNavigate={() => {
          drawer.current?.close();
          document.getElementById('overview')?.focus();
        }} />
      </dialog>
    </div>
  );
}
