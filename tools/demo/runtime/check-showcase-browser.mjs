import assert from 'node:assert/strict';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

const domain = process.env.DUSK_DEMO_REVIEW_DOMAIN ?? 'review-dusk.test';
const output = process.env.DUSK_DEMO_REVIEW_EVIDENCE;
assert.match(domain, /^[a-z][a-z0-9-]+\.test$/);
assert(output, 'Set DUSK_DEMO_REVIEW_EVIDENCE to a private screenshot directory.');
const origin = 'https://' + domain;
mkdirSync(output, { recursive: true });
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH,
  args: ['--disable-background-networking', '--no-proxy-server',
    `--host-resolver-rules=MAP ${domain} 127.0.0.1, MAP *.${domain} 127.0.0.1`],
});
const context = await browser.newContext({ ignoreHTTPSErrors: true });
const visitor = await browser.newContext({ ignoreHTTPSErrors: true });
const page = await context.newPage();
const preview = await context.newPage();
const other = await visitor.newPage();

async function capture(view, name, appearance, width) {
  await view.setViewportSize({ width, height: 900 });
  await view.emulateMedia({ colorScheme: appearance });
  await view.locator('main').waitFor();
  await view.evaluate(() => document.fonts.ready);
  await view.evaluate(async () => {
    await Promise.all([...document.images].map(image => {
      image.loading = 'eager';
      return image.decode();
    }));
  });
  assert(await view.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Horizontal overflow');
  if (width === 390 || width === 1440) {
    const { violations } = await new AxeBuilder({ page: view }).setLegacyMode()
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    assert.deepEqual(violations.map(item => item.id), [], name + ' accessibility');
  }
  await view.screenshot({ path: join(output, name + '-' + width + '-' + appearance + '.png'), fullPage: true });
}
async function captureVariants(view, name, setMode) {
  for (const mode of ['light', 'dark']) {
    await setMode?.(mode);
    for (const width of [1440, 768, 390]) await capture(view, name, mode, width);
  }
}

try {
  assert.equal((await page.goto(origin + '/')).status(), 200);
  const portalAppearance = page.getByLabel('Appearance', { exact: true });
  assert.equal(await portalAppearance.inputValue(), 'light');
  await captureVariants(page, 'portal', mode => portalAppearance.selectOption(mode));
  const previewURL = await page.getByRole('link', { name: 'View website' }).getAttribute('href');
  assert.equal((await preview.goto(previewURL)).status(), 200);
  await preview.getByRole('heading', { name: 'Design for the next move.', exact: true }).waitFor();
  await preview.locator('.showcase-hero-image').evaluate(image => image.decode());
  await captureVariants(preview, 'flagship');
  const featured = await preview.locator('.showcase-work a').first().getAttribute('href');
  assert.equal((await preview.goto(new URL(featured, previewURL).href)).status(), 200);
  await captureVariants(preview, 'article');
  assert.equal((await preview.goto(new URL('/posts', previewURL).href)).status(), 200);
  await captureVariants(preview, 'archive');
  assert.equal((await preview.goto(new URL('/de/', previewURL).href)).status(), 200);
  assert.equal(await preview.locator('html').getAttribute('lang'), 'de');
  await preview.getByRole('heading', { name: 'Design für den nächsten Schritt.', exact: true }).waitFor();
  await captureVariants(preview, 'flagship-de');
  assert.equal((await preview.goto(new URL('/de/pages/leistungen', previewURL).href)).status(), 200);
  await captureVariants(preview, 'services-de');
  assert.equal((await preview.goto(new URL('/admin/login', previewURL).href)).status(), 404);

  await page.setViewportSize({ width: 1440, height: 900 });
  await page.getByRole('button', { name: 'Start interactive demo' }).click();
  await page.getByRole('heading', { name: 'Your private demo is ready' }).waitFor();
  assert.equal(await page.locator('details.credentials').getAttribute('open'), null);
  await captureVariants(page, 'ready', mode => portalAppearance.selectOption(mode));
  const websiteURL = await page.getByRole('link', { name: 'Visit website' }).getAttribute('href');
  const loginURL = await page.getByRole('link', { name: 'Open dashboard', exact: true }).getAttribute('href');
  assert.equal(new URL(websiteURL).origin, new URL(loginURL).origin);
  await other.goto(loginURL);
  await other.getByRole('heading', { name: 'Sign in', exact: true }).waitFor();
  assert.equal(await other.getByRole('button', { name: 'Instant Demo Login' }).count(), 0);
  await page.getByRole('link', { name: 'Open dashboard', exact: true }).click();
  await page.waitForURL(loginURL);
  const instant = page.getByRole('button', { name: /instant demo login/i });
  await instant.waitFor();
  await captureVariants(page, 'sign-in');
  await instant.click();
  await page.waitForURL(new URL('/admin', loginURL).href);
  await page.getByRole('heading', { name: 'Dashboard', exact: true }).waitFor();
  await captureVariants(page, 'dashboard');
  const viewWebsite = page.getByRole('link', { name: /view website/i }).first();
  assert.equal(new URL(await viewWebsite.getAttribute('href'), loginURL).origin, new URL(websiteURL).origin);
  await page.goto(websiteURL);
  await page.getByRole('link', { name: 'Open dashboard' }).waitFor();
  await page.goto(origin + '/de/');
  await page.getByRole('heading', { name: 'Mach die Website zu deiner' }).waitFor();
  assert.equal(await page.locator('.profiles img').count(), 1);
  console.log('Private HTTPS browser paths, both visitors, responsive light/dark screenshots and axe verified.');
} finally {
  await browser.close();
}
