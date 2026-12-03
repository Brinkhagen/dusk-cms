import { describe, expect, it } from 'vitest';
import { parsePreference } from './appearance';

describe('parsePreference', () => {
  it.each(['light', 'dark', 'system'])('retains the %s preference', (value) => {
    expect(parsePreference(value)).toBe(value);
  });

  it.each([null, '', 'sepia', 'DARK'])('falls back to system for %s', (value) => {
    expect(parsePreference(value)).toBe('system');
  });
});
