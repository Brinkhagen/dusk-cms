import { useEffect, useState } from 'react';
import { adminLanguage } from './adminLanguage';
import { copy, securityActivityLabels, standardThemeDescriptions } from './copy';

type Status = {
  counts: { pages: number; posts: number } | null;
  online: boolean;
  checks: Record<string, boolean> | null;
  backups: { backups: { created: string; recovery: boolean }[] } | null;
  performance: { options: { renderCache: boolean } } | null;
  theme: { active: keyof typeof standardThemeDescriptions } | null;
  apps: number | null;
  activity: { events: { type: keyof typeof securityActivityLabels; occurredAt: string }[] } | null;
};

async function read<T>(path: string, signal: AbortSignal): Promise<T | null> {
  try {
    const response = await fetch(path, { cache: 'no-store', signal });
    return response.ok ? await response.json() as T : null;
  } catch {
    return null;
  }
}

const themeNames = {
  'brinkhagen.default': 'DUSK Default 2027',
  'brinkhagen.horizon': 'DUSK Horizon',
  'brinkhagen.studio': 'DUSK Studio',
  'brinkhagen.journal': 'DUSK Journal',
} as const;

export function Dashboard({ owner }: { owner: boolean }) {
  const [status, setStatus] = useState<Status>();
  useEffect(() => {
    const request = new AbortController();
    const safeRead = <T,>(path: string) => owner ? read<T>(path, request.signal) : Promise.resolve(null);
    async function refresh() {
      const [counts, health, security, backups, performance, theme, packages, reading, activity] = await Promise.all([
        read<Status['counts']>('/admin/overview', request.signal),
        read<{ status: string }>('/health', request.signal),
        safeRead<{ checks: Status['checks'] }>('/admin/security/status'),
        safeRead<Status['backups']>('/admin/backups'),
        safeRead<Status['performance']>('/admin/performance'),
        safeRead<Status['theme']>('/admin/themes'),
        safeRead<{ packages: { state: string }[] }>('/admin/extensions'),
        safeRead<{ enabled: boolean }>('/admin/extensions/reading-time'),
        safeRead<Status['activity']>('/admin/security/activity'),
      ]);
      if (!request.signal.aborted) {
        const apps = packages && reading ? packages.packages.filter(({ state }) => state === 'active').length
          + Number(reading.enabled) : null;
        setStatus({ counts, online: health?.status === 'ok', checks: security?.checks ?? null,
          backups, performance, theme, apps, activity });
      }
    }
    void refresh();
    return () => request.abort();
  }, [owner]);

  const days = new Intl.DateTimeFormat(adminLanguage, { dateStyle: 'medium', timeStyle: 'short' });
  const numeric = new Intl.NumberFormat(adminLanguage);
  const recent = status?.backups?.backups.find((item) => !item.recovery);
  const recentDate = recent && new Date(recent.created);
  const statusValue = status?.online ? copy.online : copy.valueUnavailable;
  const cards = [
    { label: copy.publishedPages, value: status?.counts ? numeric.format(status.counts.pages) : copy.valueUnavailable, path: 'pages' },
    { label: copy.publishedPosts, value: status?.counts ? numeric.format(status.counts.posts) : copy.valueUnavailable, path: 'posts' },
    { label: copy.siteStatus, value: statusValue, tone: status?.online ? 'ok' : 'neutral' },
    ...(owner ? [
      { label: copy.securityStatus, value: status?.checks
        ? Object.values(status.checks).every(Boolean) ? copy.checksPassed : copy.checkSite : copy.valueUnavailable, path: 'security',
      tone: status?.checks ? Object.values(status.checks).every(Boolean) ? 'ok' : 'attention' : 'neutral' },
      { label: copy.backupLatest, value: recentDate && Number.isFinite(recentDate.getTime())
        ? days.format(recentDate) : status?.backups ? copy.noBackup : copy.valueUnavailable, path: 'backups' },
      { label: copy.navPerformance, value: status?.performance?.options.renderCache ? copy.dashboardCacheEnabled
        : status?.performance ? copy.dashboardCacheOff : copy.valueUnavailable, path: 'performance' },
      { label: copy.navThemes, value: status?.theme ? themeNames[status.theme.active] : copy.valueUnavailable, path: 'themes' },
      { label: copy.navApps, value: status?.apps != null ? numeric.format(status.apps) : copy.valueUnavailable, path: 'apps' },
    ] : []),
  ];

  return <section aria-label={copy.dashboard} aria-busy={!status}>
    {!status ? <p role="status">{copy.loadingOverview}</p> : <dl className="dashboard-cards">
      {cards.map(({ label, value, path, tone }) => <div key={label} className="dashboard-card">
        <dt>{path ? <a href={`#/${path}`}>{label}</a> : label}</dt>
        <dd>{tone ? <span className="dashboard-status" data-tone={tone}>{value}</span> : value}</dd>
      </div>)}
    </dl>}
    {owner && status && <section className="dashboard-card mt-6">
      <h2 className="mb-3 text-lg font-semibold">{copy.securityActivity}</h2>
      {status.activity?.events.length ? <ul className="divide-y divide-line">
        {status.activity.events.slice(0, 5).map((event, index) => {
          const date = new Date(event.occurredAt);
          return <li key={`${event.type}-${event.occurredAt}-${index}`} className="flex flex-wrap justify-between gap-2 py-2">
            <span>{securityActivityLabels[event.type]}</span>
            {Number.isFinite(date.getTime()) && <time dateTime={event.occurredAt} className="text-sm text-muted">{days.format(date)}</time>}
          </li>;
        })}
      </ul> : <p className="text-muted">{status.activity ? copy.securityActivityEmpty : copy.valueUnavailable}</p>}
    </section>}
  </section>;
}
