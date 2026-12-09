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
import type { ReactNode } from 'react';
import { Dashboard } from './Dashboard';
import { DemoClock } from './DemoClock';
import { PreferenceMenu } from './PreferenceMenu';
import brand from '../branding/logo.svg?no-inline';
import { applyPreference, parsePreference, preferences, savePreference } from './appearance';
import type { Preference } from './appearance';
import { copy } from './copy';

const groups = [
  { title: copy.overview, links: [{ id: 'dashboard', title: copy.dashboard, icon: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z' }] },
  { title: copy.groupContent, links: [
    { id: 'pages', title: copy.pages, icon: 'M6 3h9l3 3v15H6zM9 10h6M9 14h6' },
    { id: 'posts', title: copy.posts, icon: 'M4 5h16v14H4zM7 9h10M7 13h7' },
    { id: 'media', title: copy.mediaLibrary, icon: 'M3 5h18v14H3zM3 16l5-5 5 5 3-3 5 5M16 9h.01' },
    { id: 'menus', title: copy.navMenus, icon: 'M4 6h16M4 12h16M4 18h16' },
  ] },
  { title: copy.appearance, links: [
    { id: 'themes', title: copy.navThemes, owner: true, icon: 'M3 4h18v16H3zM3 8h18M10 8v12' },
    { id: 'appearance', title: copy.navIdentity, owner: true, icon: 'M12 3a9 9 0 1 0 0 18h1a2 2 0 0 0 0-4h-.5a2 2 0 0 1 0-4H16a4 4 0 0 0 0-8zM7 11h.01M10 7h.01' },
  ] },
  { title: copy.groupExtensions, links: [
    { id: 'apps', title: copy.navApps, owner: true, icon: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM17 14v6M14 17h6' },
  ] },
  { title: copy.groupManagement, links: [
    { id: 'seo', title: copy.navSeo, icon: 'M4 18v-6m5 6V7m5 11v-4m5 4V4M3 21h18' },
    { id: 'security', title: copy.navSecurity, owner: true, icon: 'M12 3l8 3v5c0 5-4 8-8 10-4-2-8-5-8-10V6zM9 12l2 2 4-4' },
    { id: 'performance', title: copy.navPerformance, owner: true, icon: 'M4 19a9 9 0 1 1 16 0M12 15l4-5M8 19h8' },
    { id: 'backups', title: copy.navBackups, owner: true, icon: 'M4 5h16v4H4zM5 9v11h14V9M9 13h6' },
    { id: 'users', title: copy.navUsers, owner: true, icon: 'M15 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-4M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm6 0a3 3 0 0 0 0-6' },
    { id: 'settings', title: copy.navSettings, icon: 'M4 6h16M4 12h16M4 18h16M9 4v4M15 10v4M10 16v4' },
  ] },
] as const;
const links = groups.flatMap(({ links }) => [...links]);
type Screen = (typeof links)[number]['id'];
const ownerOnly = (link: (typeof links)[number]) => 'owner' in link && link.owner;

function currentRoute(): Screen {
  const name = location.hash.replace(/^#\/?/, '');
  return links.find(({ id }) => id === name)?.id ?? 'dashboard';
}

function Icon({ path }: { path: string }) {
  return <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
    strokeWidth="1.55" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={path} /></svg>;
}

function Navigation({ active, owner, compact, onNavigate }: {
  active: Screen; owner: boolean; compact?: boolean; onNavigate?: () => void;
}) {
  return <nav aria-label={copy.navigation} className="shell-nav">{groups.map(({ title, links }) => {
    const visible = links.filter((link) => owner || !ownerOnly(link));
    if (visible.length === 0) return null;
    return <div key={title}>
      {!compact && <p className="nav-group">{title}</p>}
      <ul>{visible.map(({ id, title, icon }) => <li key={id}>
        <a href={`#/${id}`} aria-current={active === id ? 'page' : undefined} title={compact ? title : undefined} onClick={onNavigate}>
          <Icon path={icon} /><span className={compact ? 'sr-only' : undefined}>{title}</span>
        </a>
      </li>)}</ul>
    </div>;
  })}</nav>;
}

function ScreenView({ screen, owner, demo, canChange, onChanged }: {
  screen: Screen; owner: boolean; demo: boolean; canChange: (form: HTMLFormElement) => boolean; onChanged: () => void;
}): ReactNode {
  switch (screen) {
    case 'dashboard': return <Dashboard owner={owner} />;
    case 'pages': return <Pages fixedCollection="pages" />;
    case 'posts': return <Pages fixedCollection="posts" />;
    case 'media': return <MediaLibrary />;
    case 'menus': return <SiteNavigation />;
    case 'themes': return <StandardThemes />;
    case 'appearance': return <SiteIdentity />;
    case 'apps': return <><ReadingTimeSettings /><ExtensionPackages />{!demo && <><TrustedReferenceSettings /><ReviewedPhpSettings /></>}</>;
    case 'security': return <><SecurityStatus /><SecurityActivity /></>;
    case 'performance': return <PerformanceSettings />;
    case 'backups': return <Backups />;
    case 'users': return <><Accounts /><ActiveSessions /></>;
    case 'settings': return <><ChangePassword canChange={canChange} onChanged={onChanged} />{!owner && <ActiveSessions />}</>;
    case 'seo': return <>
      <p className="text-muted">{copy.seoHint}</p>
      <div className="mt-4 flex flex-wrap gap-2">
        <a className="control" href="/sitemap.xml">{copy.viewSitemap}</a>
        <a className="control" href="/robots.txt">{copy.viewRobots}</a>
      </div>
      <Pages focusSeo />
    </>;
  }
}

export function App({ initialPreference }: { initialPreference: Preference }) {
  const realShell = location.pathname === '/admin';
  const [preference, setPreference] = useState(initialPreference);
  const [compact, setCompact] = useState(false);
  const [route, setRoute] = useState(currentRoute);
  const [visited, setVisited] = useState<Screen[]>([route]);
  const [expires, setExpires] = useState<number>();
  const [idleSeconds, setIdleSeconds] = useState<number>();
  const [role, setRole] = useState<'owner' | 'administrator' | null>();
  const drawer = useRef<HTMLDialogElement>(null);
  const main = useRef<HTMLElement>(null);
  const dirty = useRef(new Set<HTMLFormElement>());
  const leaving = useRef(false);
  const isDirty = (except?: HTMLFormElement) => [...dirty.current].some((form) => form !== except && form.isConnected);
  const canLeave = (except?: HTMLFormElement) => !isDirty(except) || window.confirm(copy.unsavedLeave);

  useEffect(() => {
    const source = new AbortController();
    if (realShell) void (async () => {
      try {
        const response = await fetch('/admin/session', { cache: 'no-store', signal: source.signal });
        if (!response.ok) throw new Error();
        const data = await response.json() as { identity?: { role?: string } };
        const deadline = response.headers.get('X-Dusk-Demo-Expires');
        if (deadline && /^\d{1,10}$/.test(deadline)) setExpires(Number(deadline));
        const idle = response.headers.get('X-Dusk-Demo-Idle');
        if (idle && /^\d{1,4}$/.test(idle)) setIdleSeconds(Number(idle));
        const value = data.identity?.role;
        setRole(value === 'owner' || value === 'administrator' ? value : null);
      } catch {
        if (!source.signal.aborted) setRole(null);
      }
    })();
    return () => source.abort();
  }, [realShell]);

  useEffect(() => {
    function routeChange() {
      const current = currentRoute();
      setRoute(current);
      setVisited((previous) => previous.includes(current) ? previous : [...previous, current]);
      drawer.current?.close();
      main.current?.focus();
    }
    function beforeUnload(event: BeforeUnloadEvent) {
      if (!leaving.current && isDirty()) event.preventDefault();
    }
    const desktop = matchMedia('(min-width: 64rem)');
    const closeOnDesktop = (event: MediaQueryListEvent) => {
      if (event.matches && drawer.current?.open) {
        drawer.current.close();
        main.current?.focus();
      }
    };
    window.addEventListener('hashchange', routeChange);
    window.addEventListener('beforeunload', beforeUnload);
    desktop.addEventListener('change', closeOnDesktop);
    return () => {
      window.removeEventListener('hashchange', routeChange);
      window.removeEventListener('beforeunload', beforeUnload);
      desktop.removeEventListener('change', closeOnDesktop);
    };
  }, []);

  function changeAppearance(value: string) {
    const next = parsePreference(value);
    applyPreference(next);
    savePreference(next);
    setPreference(next);
  }

  const owner = role === 'owner';
  const title = links.find(({ id }) => id === route)?.title ?? copy.dashboard;
  return <div className="min-h-dvh bg-canvas text-ink">
    <a href="#admin-main" className="skip-link" onClick={(event) => {
      event.preventDefault();
      main.current?.focus();
    }}>{copy.skip}</a>
    <div className="grid min-h-dvh lg:grid-cols-[auto_minmax(0,1fr)]">
      <aside className={`hidden border-e border-line bg-surface px-3 py-4 lg:block ${compact ? 'w-18' : 'w-62'}`}>
        <div className="mb-5 flex min-h-11 items-center gap-3 px-2">
          <img width="32" height="32" src={brand} alt="" className="size-8" />
          <span className={compact ? 'sr-only' : 'font-bold tracking-tight'}>{copy.brand}</span>
        </div>
        <Navigation active={route} owner={owner} compact={compact} />
        <button type="button" className="control mt-5 w-full" aria-label={compact ? copy.expand : copy.collapse}
          aria-expanded={!compact} onClick={() => setCompact(!compact)}>
          <Icon path={compact ? 'M9 6l6 6-6 6' : 'M15 6l-6 6 6 6'} />
          {!compact && <span>{copy.collapse}</span>}
        </button>
      </aside>

      <div className="min-w-0">
        <header className="shell-header">
          <div className="flex items-center gap-3">
            <button type="button" className="control lg:hidden" aria-label={copy.openNavigation}
              onClick={() => drawer.current?.showModal()}><Icon path="M4 6h16M4 12h16M4 18h16" /></button>
            <span className="text-sm font-semibold">{copy.administration}</span>
          </div>
          <div className="flex flex-wrap items-center gap-2 sm:justify-end">
            {expires !== undefined && <DemoClock expires={expires} idleSeconds={idleSeconds} onActivity={setExpires} />}
            <a className={route === 'dashboard' ? 'primary-control' : 'control'} href="/" target="_blank" rel="noopener">{copy.viewWebsite}</a>
            <PreferenceMenu label={copy.quickActions} summary={<Icon path="M12 4v16M4 12h16" />}>
              <a className="menu-link" href="#/pages">{copy.managePages}</a>
              <a className="menu-link" href="#/posts">{copy.managePosts}</a>
            </PreferenceMenu>
            {owner && <a className="control" href="#/security" aria-label={copy.notifications}
              title={copy.notifications}><Icon path="M5 16v-2l2-3V8a5 5 0 0 1 10 0v3l2 3v2zM10 19h4" /></a>}
            <AdminLanguagePicker canLeave={canLeave} onReload={() => { leaving.current = true; }} />
            <label>
              <span className="sr-only">{copy.appearance}</span>
              <select className="control" value={preference} onChange={(event) => changeAppearance(event.target.value)}>
                {preferences.map((mode) => <option value={mode} key={mode}>{copy[mode]}</option>)}
              </select>
            </label>
            {role && <PreferenceMenu label={copy.accountMenu} summary={<Icon path="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2M12 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8z" />}>
              <a className="menu-link" href="#/settings">{copy.navSettings}</a>
              <SignOut canLeave={canLeave} onSignedOut={() => { leaving.current = true; }} />
            </PreferenceMenu>}
          </div>
        </header>

        <main id="admin-main" tabIndex={-1} ref={main} className="mx-auto max-w-7xl px-4 py-8 sm:px-8 sm:py-10"
          onInputCapture={(event) => {
            const form = event.target instanceof Element ? event.target.closest('form') : null;
            if (form) dirty.current.add(form);
          }}
          onResetCapture={(event) => dirty.current.delete(event.target as HTMLFormElement)}>
          <h1 className="mb-6 text-3xl font-semibold tracking-tight">{title}</h1>
          {realShell && role === undefined && <p role="status">{copy.loadingOverview}</p>}
          {realShell && role === null && <a href="/admin/login">{copy.signIn}</a>}
          {role && links.some((link) => link.id === route && ownerOnly(link)) && !owner &&
            <p role="status">{copy.noScreenAccess}</p>}
          {role && visited.filter((id) => (id !== 'dashboard' || id === route)
            && !links.some((link) => link.id === id && ownerOnly(link) && !owner))
            .map((id) => <div key={id} data-admin-screen={id} hidden={id !== route}>
              <ScreenView screen={id} owner={owner} demo={expires !== undefined} canChange={canLeave} onChanged={() => { leaving.current = true; }} />
            </div>)}
        </main>
      </div>
    </div>

    <dialog ref={drawer} aria-labelledby="drawer-title"
      className="m-0 me-auto h-dvh max-h-dvh w-72 max-w-full border-e border-line bg-surface p-4 text-ink backdrop:bg-black/50 lg:hidden">
      <div className="mb-5 flex items-center justify-between gap-3">
        <h2 id="drawer-title" className="font-semibold">{copy.navigation}</h2>
        <button type="button" className="control" aria-label={copy.closeNavigation} onClick={() => drawer.current?.close()}>
          <Icon path="M6 6l12 12M6 18 18 6" />
        </button>
      </div>
      <Navigation active={route} owner={owner} onNavigate={() => {
        drawer.current?.close();
        main.current?.focus();
      }} />
    </dialog>
  </div>;
}
