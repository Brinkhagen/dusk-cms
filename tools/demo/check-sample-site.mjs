import { readFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';

const [origin, profile, manifest, archive] = process.argv.slice(2);
const data = JSON.parse(readFileSync(manifest, 'utf8'));
const evidence = process.env.DUSK_DEMO_EVIDENCE_DIRECTORY;
if (evidence) mkdirSync(evidence, { recursive: true });

function archiveEntry(path) {
  const extracted = spawnSync('python3', ['-c',
    'import sys, zipfile; sys.stdout.buffer.write(zipfile.ZipFile(sys.argv[1]).read(sys.argv[2]))',
    archive, path]);
  assert.equal(extracted.status, 0);
  return extracted.stdout;
}

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH,
  args: ['--disable-background-networking'],
});
try {
  assert.equal((await fetch(new URL('/setup', origin))).status, 404);
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const isProduct = profile === 'dusk';
  const page = await context.newPage();
  let foreignRequest = false;
  page.on('request', (request) => { foreignRequest ||= new URL(request.url()).origin !== origin; });
  for (const locale of ['en', 'de']) {
    const prefix = locale === 'de' ? '/de' : '';
    assert.equal((await page.goto(origin + prefix + '/')).status(), 200);
    assert.equal(await page.locator('html').getAttribute('lang'), locale);
    assert.equal(await page.locator('body').getAttribute('data-standard-theme'), `brinkhagen.${isProduct || profile === 'forma' ? 'default' : profile}`);
    const wordmark = page.locator(isProduct ? '.product-header .product-brand' : '.wordmark');
    assert.equal((await wordmark.textContent()).trim(), data.name);
    const heading = isProduct ? data.documents[0][locale].blocks[0].value : profile === 'forma' ? data.documents[0][locale].heading : data.name;
    assert.equal((await page.locator('h1').innerText()).replace(/\s+/g, ' ').trim(), heading);
    assert.equal(await wordmark.locator('img').getAttribute('src'), '/site-logo');
    const logo = await fetch(new URL('/site-logo', origin));
    assert.equal(logo.headers.get('content-type'), 'image/webp');
    assert.deepEqual(Buffer.from(await logo.arrayBuffer()), archiveEntry('branding/logo.webp'));
    await page.locator('#content img').first().waitFor();
    assert.ok(await page.locator('#content img').first().evaluate((image) => image.naturalWidth > 1000));
    for (const colorScheme of ['light', 'dark']) {
      await page.emulateMedia({ colorScheme });
      if (isProduct) await page.locator('[data-product-appearance]').selectOption(colorScheme);
      const { violations } = await new AxeBuilder({ page }).setLegacyMode()
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      assert.deepEqual(violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) })), [], profile + ' ' + locale + ' ' + colorScheme);
      if (evidence) {
        await page.evaluate(async () => {
          await Promise.all([...document.images].map(image => {
            image.loading = 'eager';
            return image.decode();
          }));
        });
        for (const width of [1440, 768, 390]) {
          await page.setViewportSize({ width, height: 900 });
          assert.ok(await page.locator('body').evaluate((body) => body.scrollWidth <= window.innerWidth));
          await page.screenshot({
            path: join(evidence, `${profile}-home-${locale}-${width}-${colorScheme}.png`), fullPage: true,
          });
        }
        await page.setViewportSize({ width: 1440, height: 900 });
      }
    }
    await page.setViewportSize({ width: 390, height: 900 });
    assert.ok(await page.locator('body').evaluate((body) => body.scrollWidth <= window.innerWidth));
    const mobileMenu = page.locator(isProduct ? '.product-menu' : '.mobile-navigation');
    await mobileMenu.locator('summary').click();
    const [firstPage] = data.documents.filter(({ kind }) => kind === 'page');
    await mobileMenu.getByRole('link', { name: firstPage[locale].title, exact: true }).click();
    assert.equal(await page.locator('h1').innerText(), isProduct ? firstPage[locale].blocks[0].value : firstPage[locale].title);
    if (evidence) await page.screenshot({ path: join(evidence, `${profile}-page-${locale}-390.png`), fullPage: true });
    await page.setViewportSize({ width: 1440, height: 900 });
    for (const document of data.documents) {
      const current = document[locale];
      const other = locale === 'de' ? 'en' : 'de';
      const otherPrefix = locale === 'de' ? '' : '/de';
      const listing = document.kind === 'post' ? 'posts' : 'pages';
      const route = `/${listing}/`;
      const transfer = JSON.parse(archiveEntry(`${locale}/${document.kind}/${current.slug}.json`));
      assert.equal(transfer.title, current.title);
      assert.equal(transfer.body, current.lead);
      assert.equal((await page.goto(origin + prefix + route + current.slug)).status(), 200);
      assert.equal(await page.locator('h1').innerText(), isProduct ? current.blocks[0].value : current.title);
      if (isProduct) {
        assert.ok(await page.locator('article').isVisible());
      } else {
        assert.equal(await page.locator('article h2').first().innerText(), current.heading);
        assert.ok(await page.locator('article').getByText(current.detail, { exact: true }).isVisible());
      }
      const alternate = page.getByRole('link', { name: locale === 'de' ? 'EN · English' : 'DE · Deutsch', exact: true });
      if (isProduct) await page.locator('.product-tools').getByRole('link', { name: other.toUpperCase(), exact: true }).click();
      else await alternate.first().click();
      assert.equal(await page.locator('h1').innerText(), isProduct ? document[other].blocks[0].value : document[other].title);
      assert.equal(new URL(page.url()).pathname, otherPrefix + route + document[other].slug);
      if (document.image) {
        const image = page.getByRole('img', { name: data.images[document.image][other], exact: true });
        assert.ok(await image.isVisible());
        const bytes = Buffer.from(await (await fetch(new URL(await image.getAttribute('src'), origin))).arrayBuffer());
        const media = transfer.assets[0];
        assert.equal(media.alt, data.images[document.image][locale]);
        assert.equal(createHash('sha256').update(bytes).digest('hex'), media.sha256);
        assert.deepEqual(Buffer.from(media.base64, 'base64'), bytes);
      }
    }
    assert.equal((await page.goto(origin + prefix + '/posts')).status(), 200);
    for (const document of data.documents.filter(({ kind }) => kind === 'post')) {
      assert.ok(await page.locator('main').getByRole('link', { name: document[locale].title, exact: true }).isVisible());
    }
  }
  assert.equal(foreignRequest, false);
} finally {
  await browser.close();
}
