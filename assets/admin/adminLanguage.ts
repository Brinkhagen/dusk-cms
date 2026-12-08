export const supportedLanguages = ['en', 'de'] as const;
export type AdminLanguage = typeof supportedLanguages[number];
const preferenceKey = 'dusk-admin-language';

export function parseAdminLanguage(value: string | null): AdminLanguage {
  return value === 'de' ? 'de' : 'en';
}

function readAdminLanguage(): AdminLanguage {
  try {
    return parseAdminLanguage(window.localStorage.getItem(preferenceKey));
  } catch {
    return 'en';
  }
}

export const adminLanguage = readAdminLanguage();

export function storeAdminLanguage(value: AdminLanguage): boolean {
  try {
    window.localStorage.setItem(preferenceKey, value);
    return true;
  } catch {
    return false;
  }
}
