export const preferences = ['light', 'dark', 'system'] as const;
export type Preference = (typeof preferences)[number];

const storageKey = 'dusk.appearance';

export function parsePreference(value: string | null): Preference {
  return preferences.find((preference) => preference === value) ?? 'system';
}

export function readPreference(): Preference {
  try {
    return parsePreference(localStorage.getItem(storageKey));
  } catch {
    return 'system';
  }
}

export function applyPreference(preference: Preference): void {
  // CSS resolves System before paint and tracks the OS without a script listener.
  document.documentElement.dataset.appearance = preference;
}

export function savePreference(preference: Preference): void {
  try {
    localStorage.setItem(storageKey, preference);
  } catch {
    // The control still works for the current page when storage is denied.
  }
}
