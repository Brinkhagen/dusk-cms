import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';

test('prepares an expiring verifier without a network request or plaintext token', async ({ context, page }) => {
  const url = 'http://127.0.0.1:4173/offline-verifier-fixture';
  await context.route(url, (route) => route.fulfill({
    path: 'tools/installer/setup-verifier.html',
    contentType: 'text/html',
  }));
  await page.goto(url);
  await context.setOffline(true);
  await page.getByRole('button', { name: 'Generate setup token' }).click();
  await expect(page.getByRole('status')).toContainText('expires in 15 minutes');

  const token = await page.getByLabel('Private setup token').inputValue();
  expect(token.length).toBe(64);
  const event = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Download verifier' }).click();
  const download = await event;
  const path = await download.path();
  expect(download.suggestedFilename()).toBe('state.txt');
  const content = await readFile(path, 'utf8');
  const digest = createHash('sha256').update(token).digest('hex');
  const expiry = Number(content.split(' ')[2]);
  expect(content).toBe('enabled ' + digest + ' ' + expiry);
  expect(expiry - Math.floor(Date.now() / 1000)).toBeGreaterThan(850);
  expect(expiry - Math.floor(Date.now() / 1000)).toBeLessThanOrEqual(900);
  expect(content.includes(token)).toBe(false);
});
