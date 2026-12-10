import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

const admin = '/build/admin/index.html';
const canvas = { light: 'rgb(247, 248, 250)', dark: 'rgb(17, 19, 24)' };

for (const width of [320, 768, 1024, 1440]) {
  for (const mode of ['light', 'dark'] as const) {
    test(`reflows at ${width}px in ${mode} mode`, async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      await page.emulateMedia({ colorScheme: mode, reducedMotion: 'reduce' });
      await page.goto(admin);
      await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible();
      await page.getByLabel('Appearance').selectOption(mode);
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
  await expect(control).toHaveValue('light');
  await expect(body).toHaveCSS('background-color', canvas.light);
  await control.selectOption('system');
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

test('signs the owner in and out through the session API', async ({ page }) => {
  let authenticated = false;
  await page.route(/\/admin(?:\/login)?$/, async (route) => {
    const shell = await route.fetch({ url: new URL(admin, route.request().url()).href });
    const body = (await shell.text()).replaceAll('./assets/', '/build/admin/assets/');
    await route.fulfill({ response: shell, body });
  });
  await page.route(/\/admin\/(session|logout)$/, async (route) => {
    const request = route.request();
    if (request.method() === 'GET') {
      await route.fulfill({ json: { identity: authenticated ? { role: 'owner' } : null, csrf: authenticated ? 'logout-fixture' : 'login-fixture' } });
      return;
    }
    const token = request.headers()['x-dusk-csrf'];
    if (request.url().endsWith('/logout')) {
      expect(token).toBe('logout-fixture');
      authenticated = false;
    } else {
      expect(token).toBe('login-fixture');
      const data = request.postDataJSON();
      expect(data.email).toBe('owner@example.test');
      if (data.password !== 'fixture-owner-password') {
        await route.fulfill({ status: 401 });
        return;
      }
      authenticated = true;
    }
    await route.fulfill({ status: 204 });
  });

  await page.goto('/admin/login');
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password').fill('wrong');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password').fill('fixture-owner-password');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/admin$/);
  await page.locator('summary[aria-label="Account"]').click();
  await page.getByRole('button', { name: 'Sign out' }).click();
  await expect(page).toHaveURL(/\/admin\/login$/);
  expect(authenticated).toBe(false);
});

test('keeps unsaved work while following routes and hides owner-only views for delegates', async ({ page }) => {
  await page.route(/\/admin$/, async (route) => {
    const shell = await route.fetch({ url: new URL(admin, route.request().url()).href });
    const body = (await shell.text()).replaceAll('./assets/', '/build/admin/assets/');
    await route.fulfill({ response: shell, body });
  });
  await page.route(/\/admin\/session$/, (route) =>
    route.fulfill({ json: { identity: { role: 'administrator' }, csrf: 'session-fixture' } }));
  await page.route(/\/admin\/pages\?/, (route) =>
    route.fulfill({ json: { pages: [], before: null, csrf: 'content-fixture', trashed: false } }));

  await page.goto('/admin#/pages');
  const navigation = page.getByRole('navigation', { name: 'Navigation' });
  await expect(navigation.getByRole('link', { name: 'Pages', exact: true })).toHaveAttribute('aria-current', 'page');
  await page.getByRole('button', { name: 'Manage pages' }).click();
  await page.getByLabel('Title', { exact: true }).fill('Unsaved draft fixture');
  await navigation.getByRole('link', { name: 'Posts', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Posts', exact: true })).toBeVisible();
  await page.goBack();
  await expect(page.getByLabel('Title', { exact: true })).toHaveValue('Unsaved draft fixture');
  await expect(navigation.getByRole('link', { name: 'Backups', exact: true })).toHaveCount(0);
  await page.evaluate(() => { location.hash = '/backups'; });
  await expect(page.getByText('This view is available only to the installation owner.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Manage backups' })).toHaveCount(0);
});

test('keeps the active language when a WordPress import finishes in an old view', async ({ page }) => {
  let englishLoads = 0;
  let finishImport!: () => void;
  const importPending = new Promise<void>(resolve => { finishImport = resolve; });

  await page.addInitScript(() => {
    const fetch = window.fetch.bind(window);
    window.fetch = async (...args) => {
      const response = await fetch(...args);
      if (response.url.includes('/wordpress-import')) {
        const json = response.json.bind(response);
        response.json = async () => {
          const result: unknown = await json();
          setTimeout(() => { document.documentElement.dataset.importFinished = 'true'; }, 0);
          return result;
        };
      }
      return response;
    };
  });

  await page.route(/\/admin$/, async (route) => {
    const shell = await route.fetch({ url: new URL(admin, route.request().url()).href });
    await route.fulfill({ response: shell, body: (await shell.text()).replaceAll('./assets/', '/build/admin/assets/') });
  });
  await page.route(/\/admin\/session$/, (route) =>
    route.fulfill({ json: { identity: { role: 'owner' }, csrf: 'session-fixture' } }));
  await page.route(/\/admin\/pages(?:\?|$)/, (route) => {
    const german = new URL(route.request().url()).searchParams.get('locale') === 'de';
    if (!german) englishLoads++;
    const pages = german ? [{ id: 'german', title: 'German draft', slug: 'german', published: false }] : [];
    return route.fulfill({ json: { pages, before: null, csrf: 'content-fixture', trashed: false } });
  });
  await page.route(/\/admin\/pages\/wordpress-assessment\?locale=en$/, (route) =>
    route.fulfill({ json: { reportVersion: 1, wxrVersion: '1.2', pages: 1, draftsReady: 1 } }));
  await page.route(/\/admin\/pages\/wordpress-import\?locale=en$/, async (route) => {
    await importPending;
    await route.fulfill({ status: 201, json: { imported: 1 } });
  });

  await page.goto('/admin#/pages');
  await page.getByRole('button', { name: 'Manage pages' }).click();
  await page.getByText('Check a WordPress export', { exact: true }).click();
  await page.getByLabel('WordPress export (XML)', { exact: true }).setInputFiles({
    name: 'fixture.xml', mimeType: 'application/xml', buffer: Buffer.from('<rss/>'),
  });
  await page.getByRole('button', { name: 'Check export', exact: true }).click();

  const importStarted = page.waitForRequest(request => request.url().includes('/wordpress-import'));
  await page.getByRole('button', { name: 'Import WordPress drafts', exact: true }).click();
  await importStarted;
  const before = englishLoads;
  try {
    await page.getByLabel('Content language').selectOption('de');
    await expect(page.getByRole('button', { name: 'Edit draft German draft', exact: true })).toBeVisible();
  } finally {
    finishImport();
  }
  await expect(page.locator('html')).toHaveAttribute('data-import-finished', 'true');
  await expect(page.getByRole('button', { name: 'Edit draft German draft', exact: true })).toBeVisible();
  expect(englishLoads).toBe(before);
});
