import { useState } from 'react';
import { adminLanguage, storeAdminLanguage } from './adminLanguage';
import type { AdminLanguage } from './adminLanguage';
import { copy } from './copy';
import { Globe, PreferenceMenu } from './PreferenceMenu';

export function AdminLanguagePicker({ canLeave = () => true, onReload }: {
  canLeave?: () => boolean; onReload?: () => void;
}) {
  const [error, setError] = useState(false);

  function choose(language: AdminLanguage, button: HTMLButtonElement) {
    if (language === adminLanguage) {
      const menu = button.closest('details');
      if (menu) {
        menu.open = false;
        menu.querySelector('summary')?.focus();
      }
      return;
    }
    if (!canLeave()) return;
    if (storeAdminLanguage(language)) {
      onReload?.();
      window.location.reload();
    } else {
      setError(true);
    }
  }

  const code = adminLanguage.toUpperCase();
  return <PreferenceMenu label={`${copy.language} · ${code}`} summary={<><Globe />{code}</>}>
    <button type="button" lang="de" aria-current={adminLanguage === 'de'}
      onClick={(event) => choose('de', event.currentTarget)}>Deutsch</button>
    <button type="button" lang="en" aria-current={adminLanguage === 'en'}
      onClick={(event) => choose('en', event.currentTarget)}>English</button>
    {error && <p className="p-2 text-sm" role="alert">{copy.languageStorageUnavailable}</p>}
  </PreferenceMenu>;
}
