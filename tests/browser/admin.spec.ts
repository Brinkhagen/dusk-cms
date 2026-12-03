import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

const admin = '/build/admin/index.html';
const canvas = { light: 'rgb(248, 250, 252)', dark: 'rgb(11, 13, 20)' };

for (const width of [320, 768, 1024, 1440]) {
  for (const mode of ['light', 'dark'] as const) {
    test(`reflows at ${width}px in ${mode} mode`, async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      await page.emulateMedia({ colorScheme: mode, reducedMotion: 'reduce' });
      await page.goto(admin);
      await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible();
      await expect(page.locator('body')).toHaveCSS('background-color', canvas[mode]);
      expect(await page.locator('html').evaluate((element) => element.scrollWidth)).toBe(width);
      expect((await new AxeBuilder({ page }).analyze()).violations).toEqual([]);
    });
  }
}

test('follows OS changes in System and persists explicit overrides', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.goto(admin);
  const control = page.getByLabel('Appearance');
  const body = page.locator('body');
  await expect(control).toHaveValue('system');
  await expect(body).toHaveCSS('background-color', canvas.dark);
  await page.emulateMedia({ colorScheme: 'light' });
  await expect(body).toHaveCSS('background-color', canvas.light);
  await control.selectOption('dark');
  await page.reload();
  await expect(control).toHaveValue('dark');
  await expect(body).toHaveCSS('background-color', canvas.dark);
  await control.selectOption('light');
  await page.emulateMedia({ colorScheme: 'dark' });
  await expect(body).toHaveCSS('background-color', canvas.light);
  await control.selectOption('system');
  await expect(body).toHaveCSS('background-color', canvas.dark);
});

test('moves and restores keyboard focus in the mobile drawer', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 700 });
  await page.goto(admin);
  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Skip to content' })).toBeFocused();
  await page.keyboard.press('Tab');
  const opener = page.getByRole('button', { name: 'Open navigation' });
  await expect(opener).toBeFocused();
  await page.keyboard.press('Enter');
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Close navigation' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(opener).toBeFocused();
  await page.keyboard.press('Enter');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Enter');
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('main')).toBeFocused();
});
