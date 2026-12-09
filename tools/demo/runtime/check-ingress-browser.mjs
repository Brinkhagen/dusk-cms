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
  const post = page.waitForResponse(response => response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Private Demo starten · Offset Practice' }).click();
  const result = await post;
  assert.equal((await result.request().allHeaders()).origin, origin);
  assert.equal(result.status(), 201);
  assert.ok(await page.getByRole('heading', { name: 'Deine private Demo ist bereit' }).isVisible());
  console.log('The browser issued a one-time demo through the native HTTPS form.');
} finally {
  await browser.close();
}
