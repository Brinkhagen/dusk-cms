import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const [port, certPath, keyPath] = process.argv.slice(2);
const origin = `https://127.0.0.1:${port}`;
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH,
  args: ['--disable-background-networking', '--no-proxy-server'],
});
try {
  const page = await browser.newPage({
    clientCertificates: [{ origin, certPath, keyPath }],
    ignoreHTTPSErrors: true,
  });
  assert.equal((await page.goto(origin + '/de/', { waitUntil: 'domcontentloaded' })).status(), 200);
  const appearance = page.getByLabel('Darstellung', { exact: true });
  await appearance.selectOption('dark');
  await page.reload({waitUntil:'domcontentloaded'});
  assert.equal(await appearance.inputValue(), 'dark');
  assert.equal(await page.locator('html').getAttribute('data-appearance'), 'dark');
  assert.equal(await page.locator('.profiles img').count(), 1);
  const post = page.waitForResponse(response => response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Interaktive Demo starten' }).click();
  const result = await post;
  assert.equal((await result.request().allHeaders()).origin, origin);
  assert.equal(result.status(), 201);
  assert.ok(await page.getByRole('heading', { name: 'Deine private Demo ist bereit' }).isVisible());
  assert.ok(await page.getByRole('link', { name: 'Website besuchen' }).isVisible());
  assert.ok(await page.getByRole('link', { name: 'Dashboard öffnen' }).isVisible());
  assert.equal(await page.locator('details.credentials').getAttribute('open'), null);
  await page.getByText('Zugangsdaten anzeigen', { exact: true }).click();
  assert.equal(await page.locator('details.credentials code:visible').count(), 0);
  await page.locator('dd summary').filter({ hasText: /^E-Mail-Adresse$/ }).click();
  assert.ok(await page.getByRole('button', { name: 'E-Mail-Adresse kopieren' }).isVisible());
  assert.equal(await page.locator('details.credentials code:visible').count(), 1);
  await page.locator('dd summary').filter({ hasText: /^Passwort$/ }).click();
  assert.equal(await page.locator('details.credentials code:visible').count(), 2);
  console.log('The browser issued a one-time demo through the native HTTPS form.');
} finally {
  await browser.close();
}
