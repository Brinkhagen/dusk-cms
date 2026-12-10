import { createServer } from 'node:https';
import { request } from 'node:http';
import { mkdirSync, readFileSync, unlinkSync, writeFileSync } from 'node:fs';
import { once } from 'node:events';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';

const fixture = JSON.parse(readFileSync(0, 'utf8'));
const upstream = new URL(fixture.upstream);
const origin = new URL(fixture.origin);

const proxy = createServer({
  key: readFileSync(fixture.key),
  cert: readFileSync(fixture.certificate),
}, (incoming, outgoing) => {
  const backend = request({
    hostname: upstream.hostname,
    port: upstream.port,
    path: incoming.url,
    method: incoming.method,
    headers: incoming.headers,
  }, (response) => {
    // The development ingress adds this legacy header even when the preview sets frame-ancestors.
    const headers = /^\/admin\/(?:pages|posts)\/[a-f0-9-]+\/preview(?:\?|$)/.test(incoming.url ?? '')
      ? { ...response.headers, 'x-frame-options': 'DENY' } : response.headers;
    outgoing.writeHead(response.statusCode ?? 502, headers);
    response.pipe(outgoing);
  });
  backend.on('error', () => {
    outgoing.writeHead(502).end();
  });
  incoming.pipe(backend);
});
proxy.listen(Number(origin.port), origin.hostname);
await once(proxy, 'listening');

let browser;
let step = 'offline verifier';
try {
  browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
    args: [`--ignore-certificate-errors-spki-list=${fixture.pin}`],
  });
  const offline = await browser.newContext();
  const verifierUrl = new URL('/offline-verifier-fixture', origin).href;
  await offline.route(verifierUrl, (route) => route.fulfill({ path: fixture.verifier, contentType: 'text/html' }));
  const verifier = await offline.newPage();
  verifier.setDefaultTimeout(10000);
  await verifier.goto(verifierUrl);
  await offline.setOffline(true);
  await verifier.getByRole('button', { name: 'Generate setup token' }).click();
  const download = verifier.waitForEvent('download');
  await verifier.getByRole('link', { name: 'Download verifier' }).click();
  const path = await (await download).path();
  const token = await verifier.getByLabel('Private setup token').inputValue();
  writeFileSync(fixture.state, readFileSync(path), { flag: 'wx', mode: 0o600 });
  await offline.close();

  step = 'installer and owner login';
  const ownerContext = await browser.newContext();
  const page = await ownerContext.newPage();
  page.setDefaultTimeout(10000);
  const url = new URL('/setup', origin).href;
  const first = await page.goto(url);
  if (first?.status() !== 200 || !await page.getByLabel('Setup token').isVisible()) {
    const raw = first?.headers()['x-dusk-fixture-preflight'] ?? '';
    const preflight = raw.split(',').filter((result) =>
      ['https_required', 'invalid_document_root', 'unsafe_private_storage',
        'writable_code', 'unsafe_code', 'unsupported_runtime'].includes(result)).join(',');
    step = `loading the setup form (HTTP ${first?.status() ?? 0}${preflight ? ', ' + preflight : ''})`;
    throw new Error();
  }
  const adminEvidence = process.env.DUSK_THEME_EVIDENCE_DIRECTORY;
  async function captureAdmin(name, appearance, previewWidth) {
    if (!adminEvidence) return;
    mkdirSync(adminEvidence, { recursive: true });
    const viewport = page.viewportSize();
    const previousAppearance = appearance && await appearance.inputValue();
    const previousPreviewWidth = previewWidth && await previewWidth.inputValue();
    for (const width of [390, 768, 1440]) {
      await page.setViewportSize({ width, height: 900 });
      if (previewWidth) {
        await previewWidth.selectOption(width === 390 ? 'phone' : width === 768 ? 'tablet' : 'desktop');
      }
      for (const mode of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: mode });
        if (appearance) {
          await appearance.selectOption(mode);
          await page.locator(`html[data-appearance="${mode}"]`).waitFor();
        }
        if (!await page.locator('body').evaluate((body) => body.scrollWidth <= window.innerWidth)) throw new Error();
        await page.screenshot({ path: join(adminEvidence, `admin-${name}-${width}-${mode}.png`), fullPage: true });
      }
    }
    if (viewport) await page.setViewportSize(viewport);
    if (appearance) await appearance.selectOption(previousAppearance);
    if (previewWidth) await previewWidth.selectOption(previousPreviewWidth);
    await page.emulateMedia({ colorScheme: null });
  }
  step = 'checking the internal installer locale and appearance';
  await page.emulateMedia({ colorScheme: 'dark' });
  if (await page.locator('html').getAttribute('data-appearance') !== 'light') throw new Error();
  await page.emulateMedia({ colorScheme: null });
  await page.locator('summary[aria-label="Language: English"]').click();
  await page.getByRole('link', { name: 'Deutsch', exact: true }).click();
  await page.getByRole('heading', { name: 'DUSK einrichten', exact: true }).waitFor();
  await page.getByText('Darstellung', { exact: true }).click();
  await page.getByRole('link', { name: 'Dunkel', exact: true }).click();
  await page.waitForURL(/appearance=dark$/);
  if (await page.locator('html').getAttribute('data-appearance') !== 'dark') throw new Error();
  await page.getByText('Darstellung', { exact: true }).click();
  await page.getByRole('link', { name: 'System', exact: true }).click();
  await page.getByRole('heading', { name: 'DUSK einrichten', exact: true }).waitFor();
  if (!await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--dusk-canvas').trim())) {
    throw new Error('The active setup stylesheet is missing.');
  }
  await captureAdmin('setup-de');
  await page.goto(url);
  await captureAdmin('setup-en');
  step = 'activating setup with the offline verifier';
  await page.getByLabel('Setup token').fill(token);
  await page.getByRole('button', { name: 'Continue' }).click();
  await page.getByRole('group', { name: 'Database connection' }).waitFor();
  await page.getByLabel('Host').fill('127.0.0.1');
  await page.getByLabel('Port').fill(fixture.port);
  await page.getByLabel('Database', { exact: true }).fill('dusk_test');
  await page.getByLabel('Username').fill('dusk_test');
  await page.getByLabel('Database password').fill('dusk-local-test-only');
  await page.getByLabel('Table prefix').fill(fixture.prefix);
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password', { exact: true }).fill('discardable-fixture-owner-password');
  step = 'creating the first administrator';
  const installing = page.waitForResponse((response) =>
    response.request().method() === 'POST' && response.url() === url);
  await page.getByRole('button', { name: 'Install DUSK' }).click();
  const result = await installing;
  if (result.status() !== 303) {
    step = `creating the first administrator (HTTP ${result.status()})`;
    throw new Error();
  }
  step = 'opening the installed administration login';
  await page.waitForURL(new URL('/admin/login', origin).href);
  await captureAdmin('login-en');
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password', { exact: true }).fill('discardable-fixture-owner-password');
  step = 'signing in to the installed administration';
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForURL(new URL('/admin', origin).href);
  await page.getByRole('heading', { name: 'Dashboard' }).waitFor();
  const activeScreen = page.locator('[data-admin-screen]:not([hidden])');
  async function screen(id) {
    await page.evaluate((route) => { location.hash = '/' + route; }, id);
    await page.waitForURL(new URL('/admin#/' + id, origin).href);
  }
  async function collection(id) {
    await screen(id);
    await page.getByRole('heading', { name: id === 'pages' ? 'Pages' : 'Posts', exact: true }).waitFor();
    const publishing = activeScreen.getByRole('region', { name: 'Publishing' });
    await publishing.waitFor();
    const open = publishing.getByRole('button', { name: id === 'pages' ? 'Manage pages' : 'Manage posts', exact: true });
    const title = publishing.getByLabel('Title', { exact: true });
    await open.or(title).first().waitFor();
    if (await open.isVisible()) await open.click();
    await title.waitFor();
  }
  step = 'initial draft and publication';
  await collection('pages');
  step = 'check a WordPress export without creating drafts';
  await activeScreen.getByText('Check a WordPress export', { exact: true }).click();
  await activeScreen.getByLabel('WordPress export (XML)', { exact: true }).setInputFiles({
    name: 'wordpress-fixture.xml', mimeType: 'application/xml',
    buffer: Buffer.from('<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel>' +
      '<wp:wxr_version>1.2</wp:wxr_version><item><title>WordPress fixture</title>' +
      '<wp:post_type>page</wp:post_type><wp:status>publish</wp:status></item>' +
      '<item><wp:post_type>post</wp:post_type><wp:status>publish</wp:status>' +
      '<wp:post_password>fixture-only password</wp:post_password></item></channel></rss>'),
  });
  await activeScreen.getByRole('button', { name: 'Check export', exact: true }).click();
  await activeScreen.getByText('WordPress export assessment', { exact: true }).waitFor();
  if (!await activeScreen.locator('dl div').filter({ hasText: 'Page candidates' }).getByText('1', { exact: true }).isVisible()) {
    throw new Error('The review did not report the expected candidate.');
  }
  const reportDownload = page.waitForEvent('download');
  await activeScreen.getByRole('link', { name: 'Download assessment (JSON)', exact: true }).click();
  const downloadedReport = await reportDownload;
  assert.equal(downloadedReport.suggestedFilename(), 'dusk-wordpress-assessment.json');
  assert.deepEqual(JSON.parse(readFileSync(await downloadedReport.path(), 'utf8')), {
    reportVersion: 1, wxrVersion: '1.2', pages: 1, posts: 0, attachments: 0, layoutReview: 0,
    skipped: 1, unsupportedType: 0, unsupportedStatus: 0, protectedContent: 1, draftsReady: 0, manualReview: 1,
  });
  const assessed = await page.evaluate(async () => await (await fetch('/admin/pages')).json());
  if (assessed.pages.length !== 0) throw new Error('The WordPress assessment created content.');
  step = 'initial draft and publication';
  await activeScreen.getByLabel('Title', { exact: true }).fill('Browser fixture page');
  await activeScreen.getByLabel('URL slug').fill('browser-fixture-page');
  await activeScreen.getByLabel('Body', { exact: true }).fill('<strong>Fixture content</strong>');
  step = 'render and move unsaved blocks in the live builder';
  await activeScreen.getByRole('button', { name: 'Add heading', exact: true }).click();
  await activeScreen.getByLabel('Block heading', { exact: true }).fill('Browser fixture section');
  await activeScreen.getByRole('button', { name: 'Add paragraph', exact: true }).click();
  await activeScreen.getByLabel('Block paragraph', { exact: true }).fill('Unsaved native visual content.');
  const rows = activeScreen.locator('[data-block]');
  assert.equal(await rows.count(),2);
  const paragraphId = await rows.nth(1).getAttribute('data-block');
  const paragraphRow = activeScreen.locator(`[data-block="${paragraphId}"]`);
  const moveUp = paragraphRow.locator('button[data-move="-1"]');
  await moveUp.focus();
  await moveUp.press('Enter');
  await activeScreen.getByText('Block moved to position 1 of 2.', { exact: true }).waitFor();
  assert(await paragraphRow.evaluate(row => row.contains(document.activeElement)));
  step = 'drag a native block to a different position';
  await paragraphRow.getByText('Drag block', { exact: true }).dragTo(rows.nth(1));
  assert.equal(await rows.nth(1).getAttribute('data-block'), paragraphId);
  await activeScreen.getByText('Block moved to position 2 of 2.', { exact: true }).waitFor();
  step = 'render unsaved content in the active theme';
  const liveResponse = page.waitForResponse(response => response.request().method() === 'POST'
    && new URL(response.url()).pathname === '/admin/pages/live-preview');
  await activeScreen.getByRole('button', { name: 'Open live preview', exact: true }).click();
  const liveHtml = await liveResponse;
  assert.equal(liveHtml.status(),200);
  assert.match(liveHtml.headers()['cache-control'],/no-store/);
  assert.match(liveHtml.headers()['x-robots-tag'],/noindex, nofollow/);
  assert.match(await liveHtml.text(),/Browser fixture page/);
  const liveFrame = activeScreen.locator('iframe[title="Live draft preview"]');
  const liveDocument = liveFrame.contentFrame();
  await liveDocument.getByRole('heading', { name: 'Browser fixture page', exact: true }).waitFor();
  await liveDocument.getByText('Unsaved native visual content.', { exact: true }).waitFor();
  await liveDocument.getByRole('heading', { name: 'Browser fixture section', exact: true }).waitFor();
  const draftViewport = activeScreen.getByLabel('Preview width', { exact: true });
  const liveDesktop = await liveDocument.locator('html').evaluate(() => innerWidth);
  await draftViewport.selectOption('tablet');
  await page.waitForFunction(() => document.querySelector('iframe[title="Live draft preview"]')
    ?.contentWindow?.innerWidth <= 768);
  const liveTablet = await liveDocument.locator('html').evaluate(() => innerWidth);
  await draftViewport.selectOption('phone');
  await page.waitForFunction(() => document.querySelector('iframe[title="Live draft preview"]')
    ?.contentWindow?.innerWidth <= 390);
  const livePhone = await liveDocument.locator('html').evaluate(() => innerWidth);
  assert(liveDesktop > liveTablet && liveTablet > livePhone && livePhone <= 390);
  await paragraphRow.getByLabel('Block paragraph', { exact: true }).fill('Live block updates before saving.');
  await liveDocument.getByText('Live block updates before saving.', { exact: true }).waitFor();
  step = 'keep the live preview working while entering a link destination first';
  await activeScreen.getByRole('button', { name: 'Add link', exact: true }).click();
  await activeScreen.getByLabel('Local path or HTTPS address', { exact: true }).fill('/pages/link-preview');
  await paragraphRow.getByLabel('Block paragraph', { exact: true }).fill('Live updates with an incomplete link.');
  await liveDocument.getByText('Live updates with an incomplete link.', { exact: true }).waitFor();
  await activeScreen.getByLabel('Link text', { exact: true }).fill('Complete preview link');
  await liveDocument.getByRole('link', { name: 'Complete preview link', exact: true }).waitFor();
  await captureAdmin('live-builder-en', page.getByRole('combobox', { name: 'Appearance', exact: true }), draftViewport);
  await activeScreen.getByLabel('Link text', { exact: true }).fill('');
  await liveDocument.getByRole('link', { name: 'Complete preview link', exact: true }).waitFor({ state: 'detached' });
  await rows.last().getByRole('button', { name: /remove block/i }).click();
  step = 'deny anonymous access to the private live preview';
  const anonymousBuilder = await browser.newContext();
  const anonymousLive = await anonymousBuilder.request.post(new URL('/admin/pages/live-preview', origin).href, {
    data: { title: 'Anonymous fixture', body: 'Hidden', blocks: [] },
    ignoreHTTPSErrors: true,
  });
  assert.equal(anonymousLive.status(),403);
  await anonymousBuilder.close();
  const savedPages = await page.evaluate(async () => await (await fetch('/admin/pages')).json());
  assert.equal(savedPages.pages.length,0);
  await activeScreen.getByRole('button', { name: 'Close draft preview', exact: true }).click();
  step = 'initial draft and publication';
  await activeScreen.getByText('Search and sharing', { exact: true }).click();
  await activeScreen.getByLabel('Search title', { exact: true }).fill('Browser fixture SEO title');
  await activeScreen.getByLabel('Search description').fill('Browser fixture description');
  await page.getByRole('button', { name: 'Save draft' }).click();
  await activeScreen.getByText('Draft saved.', { exact: true }).waitFor();
  const publicPage = new URL('/pages/browser-fixture-page', origin).href;
  const reader = await browser.newPage();
  const draft = await reader.goto(publicPage);
  if (draft?.status() !== 404) throw new Error('The saved draft was readable without publication.');
  await page.getByRole('button', { name: 'Publish Browser fixture page' }).click();
  await activeScreen.getByText('Page published.', { exact: true }).waitFor();
  await reader.goto(publicPage);
  await reader.getByRole('heading', { name: 'Browser fixture page' }).waitFor();
  await reader.getByText('<strong>Fixture content</strong>', { exact: true }).waitFor();
  if (await reader.title() !== 'Browser fixture SEO title') throw new Error();
  if (await reader.locator('meta[name="description"]').getAttribute('content') !== 'Browser fixture description') {
    throw new Error();
  }
  step = 'opening the published page draft';
  const openedDraft = page.waitForResponse((response) =>
    response.request().method() === 'GET' && /\/admin\/pages\/[0-9a-f-]+$/.test(new URL(response.url()).pathname));
  await page.getByRole('button', { name: 'Edit draft Browser fixture page' }).click();
  const draftStatus = (await openedDraft).status();
  if (draftStatus !== 200) {
    step = `loading the draft (HTTP ${draftStatus})`;
    throw new Error();
  }
  await page.getByRole('button', { name: 'Cancel', exact: true }).waitFor();
  step = 'entering the edited draft';
  await activeScreen.getByLabel('Title', { exact: true }).fill('Browser fixture revised');
  await activeScreen.getByLabel('Body', { exact: true }).fill('Unpublished changes');
  step = 'saving the edited draft';
  await page.getByRole('button', { name: 'Save draft' }).click();
  await activeScreen.getByText('Draft saved.', { exact: true }).waitFor();
  step = 'reading the previous published revision';
  await reader.reload();
  await reader.getByRole('heading', { name: 'Browser fixture page' }).waitFor();
  step = 'previewing the actual saved draft at three widths';
  const savedViewport = page.viewportSize();
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.getByRole('button', { name: 'Edit draft Browser fixture revised' }).click();
  await page.getByRole('button', { name: 'Preview saved draft', exact: true }).click();
  const previewFrame = activeScreen.locator('iframe[title="Saved draft preview"]');
  const previewPath = await previewFrame.getAttribute('src');
  if (!previewPath) throw new Error();
  const previewUrl = new URL(previewPath, origin).href;
  const anonymousPreview = await browser.newPage();
  const unauthenticatedPreview = await anonymousPreview.goto(previewUrl);
  if (unauthenticatedPreview?.status() !== 403) throw new Error('An anonymous request could read the saved draft.');
  await anonymousPreview.close();
  const privatePreview = await page.evaluate(async (url) => {
    const response = await fetch(url);
    return { status: response.status, cache: response.headers.get('cache-control'), robots: response.headers.get('x-robots-tag') };
  }, previewUrl);
  if (privatePreview.status !== 200 || !privatePreview.cache?.includes('no-store') ||
    !privatePreview.robots?.includes('nofollow')) throw new Error('The saved draft preview was cacheable.');
  const previewDocument = previewFrame.contentFrame();
  await previewDocument.getByRole('heading', { name: 'Browser fixture revised', exact: true }).waitFor();
  await previewDocument.getByText('Unpublished changes', { exact: true }).waitFor();
  await previewDocument.locator('body[data-standard-theme="brinkhagen.default"]').waitFor();
  const viewportOptions = page.getByLabel('Preview width', { exact: true });
  const desktopWidth = await previewDocument.locator('html').evaluate(() => window.innerWidth);
  await viewportOptions.selectOption('tablet');
  await page.waitForFunction(() => {
    const frame = document.querySelector('iframe[title="Saved draft preview"]');
    return frame?.contentWindow?.innerWidth <= 768;
  });
  const tabletWidth = await previewDocument.locator('html').evaluate(() => window.innerWidth);
  await viewportOptions.selectOption('phone');
  await page.waitForFunction(() => {
    const frame = document.querySelector('iframe[title="Saved draft preview"]');
    return frame?.contentWindow?.innerWidth <= 390;
  });
  const phoneWidth = await previewDocument.locator('html').evaluate(() => window.innerWidth);
  if (!(desktopWidth > tabletWidth && tabletWidth > phoneWidth && phoneWidth <= 390)) {
    throw new Error(`The preview widths did not resize the rendered theme (${desktopWidth}, ${tabletWidth}, ${phoneWidth}).`);
  }
  await page.getByRole('button', { name: 'Close draft preview', exact: true }).click();
  if (savedViewport) await page.setViewportSize(savedViewport);
  step = 'republishing the edited draft';
  await page.getByRole('button', { name: 'Publish Browser fixture revised' }).click();
  await activeScreen.getByText('Page published.', { exact: true }).waitFor();
  await reader.reload();
  await reader.getByRole('heading', { name: 'Browser fixture revised' }).waitFor();
  step = 'restoring an earlier revision as a draft';
  await page.getByRole('button', { name: 'Revision history Browser fixture revised' }).click();
  page.once('dialog', (dialog) => void dialog.accept());
  await page.getByRole('button', { name: 'Restore as draft Browser fixture page' }).click();
  await activeScreen.getByText('Revision restored as a draft.', { exact: true }).waitFor();
  await reader.reload();
  await reader.getByRole('heading', { name: 'Browser fixture revised' }).waitFor();
  await page.getByRole('button', { name: 'Publish Browser fixture page' }).click();
  await activeScreen.getByText('Page published.', { exact: true }).waitFor();
  await reader.reload();
  await reader.getByRole('heading', { name: 'Browser fixture page' }).waitFor();
  step = 'trash and restore publication';
  page.once('dialog', (dialog) => void dialog.accept());
  await page.getByRole('button', { name: 'Move to trash Browser fixture page' }).click();
  await activeScreen.getByText('Page moved to the trash.', { exact: true }).waitFor();
  if ((await reader.reload())?.status() !== 404) throw new Error();
  await page.getByRole('button', { name: 'View trash', exact: true }).click();
  await page.getByRole('button', { name: 'Restore page Browser fixture page' }).click();
  await activeScreen.getByText('Page restored.', { exact: true }).waitFor();
  await page.getByRole('button', { name: 'Active content', exact: true }).click();
  await reader.reload();
  await reader.getByRole('heading', { name: 'Browser fixture page' }).waitFor();
  step = 'publish a post in its own collection';
  await collection('posts');
  await activeScreen.getByLabel('Title', { exact: true }).fill('Browser fixture post');
  await activeScreen.getByLabel('URL slug').fill('browser-fixture-post');
  await activeScreen.getByLabel('Body', { exact: true }).fill('Post content');
  await activeScreen.getByLabel('Category', { exact: true }).fill('news');
  await activeScreen.getByLabel('Tags', { exact: true }).fill('release-notes, browser');
  await page.getByRole('button', { name: 'Save draft' }).click();
  await activeScreen.getByText('Draft saved.', { exact: true }).waitFor();
  const postIndex = new URL('/posts', origin).href;
  await reader.goto(postIndex);
  if (await reader.getByRole('link', { name: 'Browser fixture post' }).count() !== 0) throw new Error();
  await page.getByRole('button', { name: 'Publish Browser fixture post' }).click();
  await activeScreen.getByText('Post published.', { exact: true }).waitFor();
  await reader.reload();
  await reader.getByRole('link', { name: 'Browser fixture post' }).click();
  await reader.getByRole('heading', { name: 'Browser fixture post' }).waitFor();
  await reader.getByText('1 min read', { exact: true }).waitFor();
  step = 'disable and reactivate the bundled reading-time extension';
  await screen('apps');
  await page.getByRole('button', { name: 'Manage extensions' }).click();
  await page.getByRole('button', { name: 'Disable reading time' }).click();
  await page.getByRole('button', { name: 'Enable reading time' }).waitFor();
  await reader.reload();
  if (await reader.getByText('1 min read', { exact: true }).count() !== 0) throw new Error();
  await page.getByRole('button', { name: 'Enable reading time' }).click();
  await page.getByRole('button', { name: 'Disable reading time' }).waitFor();
  await reader.reload();
  await reader.getByText('1 min read', { exact: true }).waitFor();
  await reader.getByRole('link', { name: 'release-notes', exact: true }).click();
  await reader.waitForURL(new URL('/posts?tag=release-notes', origin).href);
  await reader.getByRole('link', { name: 'Browser fixture post' }).waitFor();
  await reader.close();
  step = 'upload and preview an authenticated library image';
  await screen('media');
  await page.getByRole('button', { name: 'Manage media' }).click();
  const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGPor/sEAAOfAgBYgAWiAAAAAElFTkSuQmCC', 'base64');
  await page.getByLabel('Image file').setInputFiles({ name: 'pixel.png', mimeType: 'image/png', buffer: pixel });
  await page.getByLabel('Alternative text').fill('Browser fixture pixel');
  await page.getByRole('button', { name: 'Upload image' }).click();
  await page.getByText('Image uploaded.', { exact: true }).waitFor();
  const preview = page.getByRole('img', { name: 'Browser fixture pixel' });
  await preview.waitFor();
  await preview.scrollIntoViewIfNeeded();
  await page.waitForFunction(() => document.querySelector('img[alt="Browser fixture pixel"]')?.naturalWidth === 1);
  step = 'publish ordered blocks and the selected image';
  await collection('pages');
  await activeScreen.getByLabel('Title', { exact: true }).fill('Browser fixture blocks');
  await activeScreen.getByLabel('URL slug').fill('browser-fixture-blocks');
  await page.getByRole('button', { name: 'Add heading', exact: true }).click();
  await activeScreen.getByLabel('Block heading').fill('Fixture section');
  await page.getByRole('button', { name: 'Add image', exact: true }).click();
  await activeScreen.getByLabel('Block image').selectOption({ label: 'Browser fixture pixel' });
  await page.getByRole('button', { name: 'Save draft' }).click();
  await activeScreen.getByText('Draft saved.', { exact: true }).waitFor();
  await page.getByRole('button', { name: 'Edit draft Browser fixture blocks' }).click();
  await page.getByRole('button', { name: 'Preview saved draft', exact: true }).click();
  const privateImage = activeScreen.locator('iframe[title="Saved draft preview"]').contentFrame()
    .getByRole('img', { name: 'Browser fixture pixel', exact: true });
  if (!(await privateImage.getAttribute('src')).startsWith('/admin/media/')) throw new Error('The preview used public media.');
  await privateImage.scrollIntoViewIfNeeded();
  if (!await privateImage.evaluate(async (image) => {
    await image.decode();
    return image.naturalWidth === 1;
  })) throw new Error('The private draft image did not render.');
  await page.getByRole('button', { name: 'Close draft preview', exact: true }).click();
  await page.getByRole('button', { name: 'Publish Browser fixture blocks' }).click();
  await activeScreen.getByText('Page published.', { exact: true }).waitFor();
  const blocksReader = await browser.newPage();
  await blocksReader.goto(new URL('/pages/browser-fixture-blocks', origin).href);
  await blocksReader.getByRole('heading', { name: 'Fixture section' }).waitFor();
  await blocksReader.waitForFunction(() => document.querySelector('img[alt="Browser fixture pixel"]')?.naturalWidth === 1);
  step = 'save and follow an authored menu link';
  await screen('menus');
  await page.getByRole('button', { name: 'Manage navigation' }).click();
  await page.getByLabel('Published destination').selectOption({ label: 'Browser fixture blocks · /pages/browser-fixture-blocks' });
  await page.getByRole('button', { name: 'Add link', exact: true }).click();
  await page.getByRole('button', { name: 'Save navigation' }).click();
  await page.getByText('Navigation saved.', { exact: true }).waitFor();
  const stylesheet = blocksReader.waitForResponse((response) =>
    new URL(response.url()).pathname === '/styles/site.css' && response.status() === 200);
  await blocksReader.goto(new URL('/', origin).href);
  await stylesheet;
  const menu = blocksReader.getByRole('navigation', { name: 'Primary navigation' });
  await menu.getByRole('link', { name: 'Browser fixture blocks' }).click();
  await blocksReader.getByRole('heading', { name: 'Browser fixture blocks' }).waitFor();
  if (await menu.getByRole('link', { name: 'Browser fixture blocks' }).getAttribute('aria-current') !== 'page') {
    throw new Error();
  }
  step = 'register, install, activate and remove a declarative package';
  await screen('apps');
  await page.getByRole('button', { name: 'Manage packages' }).click();
  await page.getByLabel('Restricted extension ZIP').setInputFiles(fixture.extensionPackage);
  const registration = page.waitForResponse((response) =>
    new URL(response.url()).pathname === '/admin/extensions' && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Register package' }).click();
  const registrationStatus = (await registration).status();
  if (registrationStatus !== 204) {
    step = `register a declarative package (HTTP ${registrationStatus})`;
    throw new Error();
  }
  await page.getByRole('heading', { name: 'DUSK Site Notice' }).waitFor();
  const desktopViewport = page.viewportSize();
  await page.setViewportSize({ width: 390, height: 900 });
  for (const colorScheme of ['light', 'dark']) {
    step = `package management accessibility in ${colorScheme} mode`;
    await page.emulateMedia({ colorScheme });
    const violations = (await new AxeBuilder({ page }).setLegacyMode().include('section[aria-labelledby="extension-packages-title"]')
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()).violations;
    if (violations.length > 0) {
      step += ` (${violations.map(({ id }) => id).join(', ')})`;
      throw new Error();
    }
    const panelFits = await page.locator('section[aria-labelledby="extension-packages-title"]')
      .evaluate((panel) => panel.scrollWidth <= panel.clientWidth);
    if (!panelFits) {
      step += ' (panel scrolls horizontally)';
      throw new Error();
    }
  }
  if (desktopViewport) await page.setViewportSize(desktopViewport);
  await page.emulateMedia({ colorScheme: null });
  const packages = page.getByRole('region', { name: 'Extension packages' });
  step = 'install a registered package';
  await packages.getByRole('button', { name: 'Install', exact: true }).click();
  const activate = packages.getByRole('button', { name: 'Activate', exact: true });
  await activate.waitFor();
  if (await activate.isEnabled()) throw new Error();
  await packages.getByRole('checkbox').check();
  step = 'activate an installed package with a capability grant';
  await activate.click();
  const deactivate = packages.getByRole('button', { name: 'Deactivate', exact: true });
  await deactivate.waitFor();
  await blocksReader.reload();
  await blocksReader.getByRole('complementary', { name: 'Site notice' })
    .getByText('Example notice from a restricted DUSK extension.').waitFor();
  step = 'deactivate, uninstall and remove a package';
  await deactivate.click();
  await packages.getByRole('button', { name: 'Uninstall', exact: true }).waitFor();
  await blocksReader.reload();
  if (await blocksReader.getByRole('complementary', { name: 'Site notice' }).count() !== 0) throw new Error();
  page.once('dialog', (dialog) => void dialog.accept());
  await packages.getByRole('button', { name: 'Uninstall', exact: true }).click();
  await packages.getByRole('button', { name: 'Remove registration' }).waitFor();
  page.once('dialog', (dialog) => void dialog.accept());
  await packages.getByRole('button', { name: 'Remove registration' }).click();
  await packages.getByText('No external packages registered.').waitFor();
  step = 'install and activate a restricted public theme';
  await page.getByLabel('Restricted extension ZIP').setInputFiles(fixture.themePackage);
  await packages.getByRole('button', { name: 'Register package' }).click();
  await packages.getByRole('heading', { name: 'Forest', exact: true }).waitFor();
  await packages.getByRole('button', { name: 'Install', exact: true }).click();
  step = 'grant the theme its public palette capability';
  const allowTheme = packages.getByLabel('Allow this version to change the public site palette.');
  await allowTheme.check();
  await activate.click();
  await deactivate.waitFor();
  await blocksReader.reload();
  await blocksReader.locator('[data-product-appearance]').selectOption('system');
  for (const [mode, expected] of [['light', 'rgb(245, 250, 244)'], ['dark', 'rgb(20, 30, 23)']]) {
    step = `restricted theme palette in ${mode} mode`;
    await blocksReader.emulateMedia({ colorScheme: mode });
    await blocksReader.reload();
    const body = blocksReader.locator('body[data-theme-profile="forest"]');
    if (await body.evaluate((element) => getComputedStyle(element).backgroundColor) !== expected) throw new Error();
  }
  step = 'restore the default theme upon deactivation';
  await deactivate.click();
  await packages.getByRole('button', { name: 'Uninstall', exact: true }).waitFor();
  await blocksReader.reload();
  if (await blocksReader.locator('body').getAttribute('data-theme-profile') !== null) throw new Error();
  step = 'explicitly approve and revoke the shipped trusted PHP build';
  await page.getByRole('button', { name: 'Review trusted PHP reference' }).click();
  const trust = page.getByRole('region', { name: 'Trusted PHP reference' });
  const approve = trust.getByRole('button', { name: 'Approve and enable' });
  await approve.waitFor();
  if (await approve.isEnabled()) throw new Error();
  await trust.getByRole('checkbox').check();
  await approve.click();
  const revoke = trust.getByRole('button', { name: 'Revoke approval and disable' });
  await revoke.waitFor();
  await blocksReader.reload();
  await blocksReader.getByText('Rendered by the DUSK trusted PHP reference extension.').waitFor();
  await revoke.click();
  await approve.waitFor();
  await blocksReader.reload();
  if (await blocksReader.getByText('Rendered by the DUSK trusted PHP reference extension.').count() !== 0) throw new Error();

  step = 'review external PHP packages without loading their code';
  await page.getByRole('button', { name: 'Review external PHP packages' }).click();
  const reviewed = page.getByRole('region', { name: 'Reviewed external PHP packages' });
  const reviewedBaseline = reviewed.getByRole('listitem').filter({ hasText: 'Reviewed fixture · 1.0.0' });
  const broken = reviewed.getByRole('listitem').filter({ hasText: 'Reviewed fixture · 2.0.0' });
  const incompatible = reviewed.getByRole('listitem').filter({ hasText: 'Reviewed fixture · 3.0.0' });
  const approveFirst = reviewedBaseline.getByRole('button', { name: 'Approve this package' });
  await approveFirst.waitFor();
  if (await approveFirst.isEnabled() || await incompatible.getByRole('checkbox').isEnabled()) throw new Error();
  await blocksReader.reload();
  const credit = blocksReader.getByText('<em>Reviewed fixture v1</em>', { exact: true });
  if (await credit.count() !== 0) throw new Error();

  step = 'reviewed PHP accessibility in light and dark mode';
  await page.setViewportSize({ width: 390, height: 900 });
  for (const colorScheme of ['light', 'dark']) {
    await page.emulateMedia({ colorScheme });
    const violations = (await new AxeBuilder({ page }).setLegacyMode().include('section[aria-labelledby="reviewed-php-title"]')
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()).violations;
    if (violations.length > 0) {
      step += ` (${colorScheme}: ${violations.map(({ id }) => id).join(', ')})`;
      throw new Error();
    }
    if (!await reviewed.evaluate((panel) => panel.scrollWidth <= panel.clientWidth)) throw new Error();
  }
  if (desktopViewport) await page.setViewportSize(desktopViewport);
  await page.emulateMedia({ colorScheme: null });

  step = 'approve the exact reviewed build and escape its public text';
  await reviewedBaseline.getByRole('checkbox').check();
  await approveFirst.click();
  await reviewedBaseline.getByRole('button', { name: 'Revoke package approval' }).waitFor();
  await blocksReader.reload();
  await credit.waitFor();
  if (await blocksReader.locator('em').filter({ hasText: 'Reviewed fixture v1' }).count() !== 0) throw new Error();

  step = 'recover from a failed public contribution with an explicit version rollback';
  const switchVersion = 'Approve and switch version';
  await broken.getByRole('checkbox').check();
  await broken.getByRole('button', { name: switchVersion }).click();
  await broken.getByRole('button', { name: 'Revoke package approval' }).waitFor();
  if ((await blocksReader.reload())?.status() !== 200 || await credit.count() !== 0) throw new Error();
  await reviewedBaseline.getByRole('checkbox').check();
  await reviewedBaseline.getByRole('button', { name: switchVersion }).click();
  await reviewedBaseline.getByRole('button', { name: 'Revoke package approval' }).waitFor();
  await blocksReader.reload();
  await credit.waitFor();
  await reviewedBaseline.getByRole('button', { name: 'Revoke package approval' }).click();
  await approveFirst.waitFor();
  await blocksReader.reload();
  if (await credit.count() !== 0) throw new Error();

  await blocksReader.close();
  step = 'delegated accounts and password rotation';
  await screen('users');
  await page.getByRole('button', { name: 'Manage accounts' }).click();
  await page.getByLabel('Email').fill('delegated-browser@example.test');
  await page.getByLabel('Password', { exact: true }).fill('disposable-delegated-password');
  await page.getByRole('button', { name: 'Create administrator' }).click();
  await page.getByText('Administrator created.', { exact: true }).waitFor();
  page.once('dialog', (dialog) => void dialog.accept());
  await page.getByRole('button', { name: 'Disable administrator delegated-browser@example.test' }).click();
  await page.getByText('Administrator disabled.', { exact: true }).waitFor();
  step = 'run a real system check';
  await screen('security');
  const securityStatus = page.getByRole('region', { name: 'Security status' });
  await securityStatus.getByRole('button', { name: 'Run system checks' }).click();
  await securityStatus.getByText('Private request limiter storage', { exact: true }).waitFor();
  await securityStatus.getByRole('listitem').filter({ hasText: 'Private request limiter storage' })
    .getByText('Passed', { exact: true }).waitFor();
  await securityStatus.getByRole('button', { name: 'Compare release files' }).click();
  await securityStatus.getByText('A valid release inventory is unavailable.', { exact: true }).waitFor();
  step = 'read actual security audit events as the owner';
  await page.getByRole('button', { name: 'View security activity' }).click();
  const activity = page.getByRole('region', { name: 'Security activity' });
  await activity.getByText('Administrator disabled', { exact: true }).waitFor();
  await activity.getByText('Administrator created', { exact: true }).waitFor();
  await activity.getByText(/New security notifications: [1-9][0-9]*/).waitFor();
  await activity.getByRole('button', { name: 'Mark notifications as read', exact: true }).click();
  await activity.getByText(/New security notifications:/).waitFor({ state: 'hidden' });
  await activity.getByRole('button', { name: 'Refresh activity', exact: true }).click();
  await activity.getByText('Administrator disabled', { exact: true }).waitFor();
  if (await activity.getByText(/New security notifications:/).count() !== 0) throw new Error();
  await page.setViewportSize({ width: 390, height: 900 });
  for (const colorScheme of ['light', 'dark']) {
    await page.emulateMedia({ colorScheme });
    const violations = (await new AxeBuilder({ page }).setLegacyMode()
      .include('section[aria-labelledby="security-activity-title"], section[aria-labelledby="security-status-title"]')
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()).violations;
    if (violations.length > 0) {
      step += ` (${colorScheme}: ${violations.map(({ id }) => id).join(', ')})`;
      throw new Error();
    }
    if (!await activity.evaluate((panel) => panel.scrollWidth <= panel.clientWidth)) throw new Error();
  }
  if (desktopViewport) await page.setViewportSize(desktopViewport);
  await page.emulateMedia({ colorScheme: null });
  step = 'configure the native theme and verify its published identity';
  await screen('appearance');
  await page.getByRole('button', { name: 'Manage website appearance' }).click();
  const identity = page.getByRole('region', { name: 'Website appearance' });
  step = 'open owner website identity form';
  await identity.getByRole('textbox', { name: 'Website name', exact: true }).fill('Fixture Studio');
  await identity.getByRole('textbox', { name: 'Tagline', exact: true }).fill('A website built with DUSK');
  step = 'choose the existing native logo';
  const logo = await identity.getByRole('option', { name: /Browser fixture pixel/ }).getAttribute('value');
  if (!logo) throw new Error();
  await identity.getByRole('combobox', { name: 'Logo', exact: true }).selectOption(logo);
  step = 'choose native appearance settings';
  await identity.getByRole('combobox', { name: 'Website color mode', exact: true }).selectOption('dark');
  await identity.getByRole('combobox', { name: 'Default palette', exact: true }).selectOption('copper');
  await identity.getByRole('combobox', { name: 'Website layout', exact: true }).selectOption('list');
  step = 'save the native appearance settings';
  const saveIdentity = page.waitForResponse((response) =>
    new URL(response.url()).pathname === '/admin/site-identity' && response.request().method() === 'POST');
  await identity.getByRole('button', { name: 'Save website appearance' }).click();
  const identityStatus = (await saveIdentity).status();
  if (identityStatus !== 204) {
    step += ` (HTTP ${identityStatus})`;
    throw new Error();
  }
  await identity.getByText('Website appearance saved.', { exact: true }).waitFor();
  step = 'export, stage and apply a native website appearance file';
  await identity.getByText('Transfer website appearance', { exact: true }).click();
  const appearanceDownload = page.waitForEvent('download');
  await identity.getByRole('button', { name: 'Download appearance', exact: true }).click();
  const appearanceFile = await appearanceDownload;
  const originalAppearance = JSON.parse(readFileSync(await appearanceFile.path(), 'utf8'));
  if (appearanceFile.suggestedFilename() !== 'dusk-appearance.json'
    || originalAppearance.schema !== 1 || 'logo' in originalAppearance.appearance) throw new Error();
  const importAppearance = async (data) => identity.getByLabel('DUSK appearance JSON', { exact: true }).setInputFiles({
    name: 'dusk-appearance.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(data)),
  });
  const updatedAppearance = { ...originalAppearance, appearance: { ...originalAppearance.appearance, name: 'Transfer preview' } };
  await importAppearance({ ...updatedAppearance, appearance: { ...updatedAppearance.appearance, logo } });
  await identity.getByText('This appearance file is invalid.', { exact: true }).waitFor();
  await importAppearance(updatedAppearance);
  await identity.getByText('Review the imported values and save to apply them.', { exact: true }).waitFor();
  if (await identity.getByRole('textbox', { name: 'Website name', exact: true }).inputValue() !== 'Transfer preview'
    || await identity.getByRole('combobox', { name: 'Logo', exact: true }).inputValue() !== logo) throw new Error();
  const identityReader = await browser.newPage();
  await identityReader.goto(new URL('/', origin).href);
  await identityReader.getByRole('link', { name: 'Fixture Studio', exact: true }).waitFor();
  await identity.getByRole('button', { name: 'Save website appearance', exact: true }).click();
  await identity.getByText('Website appearance saved.', { exact: true }).waitFor();
  await identityReader.reload();
  await identityReader.getByRole('link', { name: 'Transfer preview', exact: true }).waitFor();
  await identityReader.close();
  await importAppearance(originalAppearance);
  await identity.getByText('Review the imported values and save to apply them.', { exact: true }).waitFor();
  await identity.getByRole('button', { name: 'Save website appearance', exact: true }).click();
  await identity.getByText('Website appearance saved.', { exact: true }).waitFor();

  step = 'publish a native featured image on a post';
  await collection('posts');
  await activeScreen.getByLabel('Title', { exact: true }).fill('Cover fixture article');
  await activeScreen.getByLabel('URL slug').fill('cover-fixture');
  await page.getByRole('button', { name: 'Add heading', exact: true }).click();
  await activeScreen.getByLabel('Block heading').fill('First authored section');
  await page.getByRole('button', { name: 'Add image', exact: true }).click();
  await activeScreen.getByLabel('Block image').selectOption(logo);
  await page.getByRole('button', { name: 'Save draft' }).click();
  await page.getByRole('button', { name: 'Publish Cover fixture article' }).click();
  await activeScreen.getByText('Post published.', { exact: true }).waitFor();
  const themeReader = await browser.newPage({ viewport: { width: 390, height: 900 }, colorScheme: 'light' });
  await themeReader.goto(new URL('/posts', origin).href);
  await themeReader.getByRole('link', { name: 'Fixture Studio' }).waitFor();
  await themeReader.locator('img[src="/site-logo"]').waitFor();
  const themedBody = themeReader.locator('body[data-appearance="dark"][data-layout="list"]');
  if (await themedBody.evaluate((body) => getComputedStyle(body).colorScheme) !== 'dark') throw new Error();
  await themeReader.getByRole('img', { name: 'Browser fixture pixel' }).waitFor();
  await themeReader.getByRole('link', { name: 'Cover fixture article' }).click();
  await themeReader.locator('.story-cover img').waitFor();
  const coverMeta = await themeReader.locator('meta[property="og:image"]').getAttribute('content');
  if (!coverMeta || new URL(coverMeta).origin !== origin.origin || !new URL(coverMeta).pathname.startsWith('/media/')
    || await themeReader.locator('meta[property="og:image:alt"]').getAttribute('content') !== 'Browser fixture pixel') {
    throw new Error();
  }
  await themeReader.getByRole('heading', { name: 'First authored section' }).waitFor();
  if (await themeReader.getByRole('img', { name: 'Browser fixture pixel' }).count() !== 1) throw new Error();
  const themeFindings = (await new AxeBuilder({ page: themeReader }).setLegacyMode()
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()).violations;
  if (themeFindings.length > 0) {
    step += ` (${themeFindings.map(({ id }) => id).join(', ')})`;
    throw new Error();
  }
  if (!await themeReader.locator('body').evaluate((body) => body.scrollWidth <= window.innerWidth)) throw new Error();
  await themeReader.close();
  step = 'import and export a native text draft through the browser';
  await activeScreen.getByText('Native content transfer', { exact: true }).click();
  const nativeTransfer = {
    format: 'dusk-content', schema: 1, kind: 'post', slug: 'portable-source', title: 'Portable post',
    body: 'Portable text', blocks: [{ type: 'heading', value: 'A native heading' }],
    category: 'news', tags: ['fixtures'], seo: { title: 'Portable SEO', description: '', index: false },
  };
  await activeScreen.getByLabel('DUSK content JSON', { exact: true }).setInputFiles({
    name: 'dusk-content.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(nativeTransfer)),
  });
  await activeScreen.getByLabel('New content slug', { exact: true }).fill('portable-draft');
  await page.getByRole('button', { name: 'Import as draft', exact: true }).click();
  await activeScreen.getByText('Content imported as a draft.', { exact: true }).waitFor();
  const transferDownload = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Export draft Portable post', exact: true }).click();
  if ((await transferDownload).suggestedFilename() !== 'dusk-content.json') throw new Error();
  step = 'round-trip a draft with its original native cover';
  const mediaDownload = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Export draft Cover fixture article', exact: true }).click();
  const downloadedMedia = JSON.parse(readFileSync(await (await mediaDownload).path(), 'utf8'));
  if (downloadedMedia.schema !== 2 || downloadedMedia.assets.length !== 1) throw new Error();
  downloadedMedia.title = 'Portable covered draft';
  await activeScreen.getByLabel('DUSK content JSON', { exact: true }).setInputFiles({
    name: 'dusk-content-with-images.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(downloadedMedia)),
  });
  await activeScreen.getByLabel('New content slug', { exact: true }).fill('portable-cover-draft');
  await page.getByRole('button', { name: 'Import as draft', exact: true }).click();
  await page.getByRole('button', { name: 'Publish Portable covered draft', exact: true }).waitFor();
  const mediaReader = await browser.newPage();
  if ((await mediaReader.goto(new URL('/posts/portable-cover-draft', origin).href))?.status() !== 404) {
    throw new Error();
  }
  await mediaReader.close();
  step = 'restore system color mode before comparing theme previews';
  await screen('appearance');
  await identity.getByRole('combobox', { name: 'Website color mode', exact: true }).selectOption('system');
  await identity.getByRole('button', { name: 'Save website appearance' }).click();
  await identity.getByText('Website appearance saved.', { exact: true }).waitFor();
  step = 'verify the bundled standard themes and private gallery previews';
  await screen('themes');
  const availableThemes = await page.evaluate(async () => {
    const response = await fetch('/admin/themes');
    if (!response.ok) throw new Error();
    return (await response.json()).available;
  });
  if (JSON.stringify(availableThemes) !== '["brinkhagen.default"]') throw new Error();
  if (await page.evaluate(async () => (await fetch('/admin/themes/brinkhagen.horizon/preview')).status) !== 404) {
    throw new Error();
  }
  // The rest of the matrix uses the same content to exercise a pre-policy installation.
  unlinkSync(join(fixture.state, '..', 'theme-policy'));
  await page.getByRole('button', { name: 'Open theme gallery' }).click();
  const gallery = page.getByRole('region', { name: 'Standard themes' });
  const previewPage = await page.context().newPage();
  let foreignThemeRequest = false;
  previewPage.on('request', (request) => {
    if (new URL(request.url()).origin !== origin.origin) foreignThemeRequest = true;
  });
  const publicTheme = await browser.newPage();
  const views = {
    default: { home: '.home-editorial', archive: '.post-cards', document: '.story-default' },
    horizon: { home: '.horizon-intro', archive: '.horizon-stories', document: '.horizon-document' },
    studio: { home: '.studio-intro', archive: '.studio-grid', document: '.studio-document' },
    journal: { home: '.journal-edition-grid', archive: '.journal-stories', document: '.journal-document' },
  };
  for (const [id, label, style] of [
    ['default', 'DUSK Default 2027', 'site'],
    ['horizon', 'DUSK Horizon', 'horizon'],
    ['studio', 'DUSK Studio', 'studio'],
    ['journal', 'DUSK Journal', 'journal'],
  ]) {
    step = `verify the bundled ${label} preview`;
    if (id !== 'default') {
      const configure = gallery.getByRole('button', { name: `Configure ${label}`, exact: true });
      await configure.click();
      await gallery.getByRole('combobox', { name: 'Website color mode', exact: true }).selectOption('system');
      await gallery.getByRole('button', { name: 'Save website appearance', exact: true }).click();
      await gallery.getByText('Theme change saved.', { exact: true }).waitFor();
      await configure.click();
    }
    const href = await gallery.getByRole('link', { name: `Preview ${label}`, exact: true }).getAttribute('href');
    if (!href) throw new Error();
    const previewResponse = await previewPage.goto(new URL(href, origin).href);
    const matchingStyle = await previewPage.evaluate((path) => [...document.styleSheets].some((sheet) =>
      sheet.href !== null && new URL(sheet.href).pathname === path && sheet.cssRules.length > 0),
    `/styles/${style}.css`);
    if (!matchingStyle) { step += ' (stylesheet)'; throw new Error(); }
    if (previewResponse?.status() !== 200 || previewResponse.headers()['x-robots-tag'] !== 'noindex, nofollow') {
      throw new Error();
    }
    const root = previewPage.locator(`body[data-standard-theme="brinkhagen.${id}"]`);
    step = `verify the ${label} public projection`;
    await root.waitFor();
    await root.locator(views[id].home).waitFor();
    await previewPage.getByRole('link', { name: 'Cover fixture article', exact: true }).waitFor();
    const cover = previewPage.locator('#content img').first();
    await cover.waitFor();
    if (!await cover.evaluate((element) => element.getBoundingClientRect().height > 75)) {
      step += ' (collapsed cover)';
      throw new Error();
    }
    if (await previewPage.getByText('Portable post', { exact: true }).count() !== 0) throw new Error();
    for (const width of [320, 390, 768, 1440, 1920]) {
      await previewPage.setViewportSize({ width, height: 900 });
      if (!await root.evaluate((body) => body.scrollWidth <= window.innerWidth)) {
        step += ` (layout at ${width}px)`;
        throw new Error();
      }
    }
    await previewPage.setViewportSize({ width: 390, height: 900 });
    await previewPage.keyboard.press('Tab');
    if (!await previewPage.locator('.skip').evaluate((skip) => skip === document.activeElement)) {
      step += ' (skip-link keyboard focus)';
      throw new Error();
    }
    let previousBackground;
    for (const colorScheme of ['light', 'dark']) {
      await previewPage.emulateMedia({ colorScheme });
      const background = await root.evaluate((body) => getComputedStyle(body).backgroundColor);
      if (previousBackground === background) { step += ' (system color mode)'; throw new Error(); }
      previousBackground = background;
      const issues = (await new AxeBuilder({ page: previewPage }).setLegacyMode()
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()).violations;
      if (issues.length > 0) {
        step += ` (${colorScheme}: ${issues.map(({ id }) => id).join(', ')})`;
        throw new Error();
      }
    }
  }
  step = 'verify all theme assets use the installation origin';
  if (foreignThemeRequest) throw new Error();
  step = 'inspect the current administrative session';
  await screen('users');
  await page.getByText('Active sessions', { exact: true }).click();
  await page.getByText('This session', { exact: true }).waitFor();
  if (await page.getByRole('button', { name: /Sign out session/ }).count() !== 0) throw new Error();
  await page.getByText('Active sessions', { exact: true }).click();
  step = 'publish and switch between linked English and German posts';
  await screen('posts');
  await page.getByRole('button', { name: 'Add translation for Cover fixture article', exact: true }).click();
  const languagePicker = page.getByRole('combobox', { name: 'Content language', exact: true });
  if (await languagePicker.inputValue() !== 'de') throw new Error();
  const germanTitle = 'Veröffentlichungsrichtlinien und Wiederherstellungsmöglichkeiten für deutschsprachige Inhalte';
  await activeScreen.getByLabel('Title', { exact: true }).fill(germanTitle);
  await activeScreen.getByLabel('URL slug', { exact: false }).fill('deutscher-beitrag');
  await page.getByRole('button', { name: 'Save draft', exact: true }).click();
  await page.getByRole('button', { name: `Publish ${germanTitle}`, exact: true }).click();
  await activeScreen.getByText('Post published.', { exact: true }).waitFor();
  await publicTheme.goto(new URL('/posts/cover-fixture', origin).href);
  await publicTheme.getByRole('link', { name: 'DE · Deutsch', exact: true }).click();
  await publicTheme.getByRole('heading', { name: germanTitle, exact: true }).waitFor();
  if (await publicTheme.locator('html').getAttribute('lang') !== 'de') throw new Error();
  await publicTheme.setViewportSize({ width: 320, height: 900 });
  if (!await publicTheme.locator('body').evaluate((body) => body.scrollWidth <= window.innerWidth)) throw new Error();
  await publicTheme.locator('.mobile-navigation summary').press('Enter');
  await publicTheme.getByRole('link', { name: 'EN · English', exact: true }).click();
  await publicTheme.getByRole('heading', { name: 'Cover fixture article', exact: true }).waitFor();
  await languagePicker.selectOption('en');
  step = 'configure and measure public rendering in the owner dashboard';
  await screen('performance');
  const performance = page.getByRole('region', { name: 'Performance', exact: true });
  await performance.getByRole('button', { name: 'Open performance settings', exact: true }).click();
  await performance.getByRole('checkbox', { name: 'Expose public Server-Timing', exact: true }).check();
  await performance.getByRole('button', { name: 'Save performance settings', exact: true }).click();
  await performance.getByText('Performance settings saved.', { exact: true }).waitFor();
  await performance.getByRole('button', { name: 'Measure the public home page', exact: true }).click();
  await performance.getByText(/Server time: [\d.,]+ ms\./).waitFor();
  await screen('themes');
  await gallery.getByRole('button', { name: 'Configure DUSK Studio', exact: true }).click();
  await gallery.getByRole('combobox', { name: 'Website color mode', exact: true }).selectOption('dark');
  await gallery.getByRole('button', { name: 'Save website appearance', exact: true }).click();
  await gallery.getByText('Theme change saved.', { exact: true }).waitFor();
  step = 'activate and recover the theme without changing the published article';
  await screen('themes');
  await gallery.getByRole('button', { name: 'Activate DUSK Studio', exact: true }).click();
  await gallery.getByText('Theme change saved.', { exact: true }).waitFor();
  await publicTheme.goto(new URL('/posts/cover-fixture', origin).href);
  await publicTheme.locator('body[data-standard-theme="brinkhagen.studio"][data-appearance="dark"] .story-cover img').waitFor();
  await gallery.getByRole('button', { name: 'Activate DUSK Default 2027', exact: true }).click();
  await gallery.getByText('Theme change saved.', { exact: true }).waitFor();
  await publicTheme.reload();
  await publicTheme.locator('body[data-standard-theme="brinkhagen.default"] .story-cover img').waitFor();
  page.once('dialog', (dialog) => void dialog.accept());
  await gallery.getByRole('button', { name: 'Reset theme settings', exact: true }).click();
  await gallery.getByText('Theme change saved.', { exact: true }).waitFor();
  if (await gallery.getByRole('combobox', { name: 'Website color mode', exact: true }).inputValue() !== 'light') {
    throw new Error();
  }
  const evidenceDirectory = process.env.DUSK_THEME_EVIDENCE_DIRECTORY;
  const touchVisitor = await browser.newContext({ hasTouch: true, viewport: { width: 390, height: 900 } });
  const touchPage = await touchVisitor.newPage();
  const samples = [];
  const anonymousLogin = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  const ownerDashboard = await ownerContext.newPage();
  const sharedAdminStyle = new Map();
  async function checkSharedAdminAppearance(view, name, scope, theme) {
    const preference = view.getByRole('combobox', { name: 'Appearance', exact: true });
    const previous = await preference.inputValue();
    await preference.selectOption('system');
    for (const colorScheme of ['light', 'dark']) {
      await view.emulateMedia({ colorScheme });
      const current = await view.evaluate(() => ({
        background: getComputedStyle(document.body).backgroundColor,
        styles: [...document.styleSheets].map(({ href }) => href && new URL(href).pathname).filter(Boolean),
      }));
      if (current.styles.length === 0 || current.styles.some((path) => !path.startsWith('/build/admin/'))) {
        throw new Error('Public stylesheet loaded in DUSK administration.');
      }
      const key = `${name}-${colorScheme}`;
      const style = JSON.stringify(current);
      if (sharedAdminStyle.has(key) && sharedAdminStyle.get(key) !== style) throw new Error('Public theme changed the admin appearance.');
      if (!sharedAdminStyle.has(key)) {
        sharedAdminStyle.set(key, style);
        const { violations } = await new AxeBuilder({ page: view }).setLegacyMode().include(scope)
          .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
        if (violations.length) throw new Error(violations.map(({ id }) => id).join(', '));
      }
      if (evidenceDirectory) await view.screenshot({
        path: join(evidenceDirectory, `shared-${name}-${theme}-${colorScheme}.png`),
      });
    }
    if (sharedAdminStyle.get(`${name}-light`) === sharedAdminStyle.get(`${name}-dark`)) {
      throw new Error('System appearance did not respond to the browser color preference.');
    }
    await preference.selectOption(previous);
  }
  if (evidenceDirectory) {
    mkdirSync(evidenceDirectory, { recursive: true });
    const adminAppearance = page.getByRole('combobox', { name: 'Appearance', exact: true });
    const previousAppearance = await adminAppearance.inputValue();
    for (const mode of ['light', 'dark']) {
      await adminAppearance.selectOption(mode);
      await gallery.screenshot({ path: join(evidenceDirectory, `owner-gallery-${mode}.png`) });
    }
    await adminAppearance.selectOption(previousAppearance);
  }
  for (const [id, label] of [
    ['horizon', 'DUSK Horizon'], ['studio', 'DUSK Studio'], ['journal', 'DUSK Journal'], ['default', 'DUSK Default 2027'],
  ]) {
    step = `activate ${label} for the public review`;
    await gallery.getByRole('button', { name: `Activate ${label}`, exact: true }).click();
    await gallery.getByText('Theme change saved.', { exact: true }).waitFor();
    await touchPage.goto(new URL('/de/', origin).href);
    await touchPage.locator(`body[data-standard-theme="brinkhagen.${id}"]`).waitFor();
    step = `compare the actual sign-in and dashboard under active theme ${label}`;
    await anonymousLogin.goto(new URL('/admin/login', origin).href);
    await anonymousLogin.getByRole('heading', { name: 'Sign in', exact: true }).waitFor();
    await checkSharedAdminAppearance(anonymousLogin, 'login', 'main', id);
    await ownerDashboard.goto(new URL('/admin', origin).href);
    await ownerDashboard.getByRole('region', { name: 'Dashboard', exact: true }).waitFor();
    await ownerDashboard.getByText(label, { exact: true }).waitFor();
    await checkSharedAdminAppearance(ownerDashboard, 'dashboard', '#admin-main', id);
    await ownerDashboard.goto(previewUrl);
    await ownerDashboard.locator(`body[data-standard-theme="brinkhagen.${id}"]`).waitFor();
    step = `open ${label} article using touch navigation`;
    await touchPage.locator('.mobile-navigation summary').tap();
    await touchPage.locator('.mobile-navigation').getByRole('link', { name: 'Beiträge', exact: true }).tap();
    step = `verify the ${label} archive and open its article`;
    await touchPage.locator(views[id].archive).waitFor();
    await touchPage.getByRole('link', { name: germanTitle, exact: true }).tap();
    await touchPage.getByRole('heading', { name: germanTitle, exact: true }).waitFor();
    await touchPage.locator(views[id].document).waitFor();
    await touchPage.setViewportSize({ width: 768, height: 900 });
    step = `verify long German text at 200% CSS zoom on ${label}`;
    if (!await touchPage.evaluate(() => {
      document.body.style.zoom = '2';
      return document.documentElement.scrollWidth <= window.innerWidth;
    })) throw new Error();
    step = `verify the ${label} document projection`;
    const standalone = await touchPage.goto(publicPage);
    if (standalone?.status() !== 200 || await touchPage.locator('h1').count() !== 1) throw new Error();
    await touchPage.locator(views[id].document).waitFor();
    await touchPage.goto(new URL('/posts/cover-fixture', origin).href);
    const document = touchPage.locator(views[id].document);
    if (await document.locator('.story-cover img[itemprop="image"]').count() !== 1) throw new Error();
    for (const colorScheme of ['light', 'dark']) {
      await touchPage.emulateMedia({ colorScheme });
      const { violations } = await new AxeBuilder({ page: touchPage }).setLegacyMode()
        .include(views[id].document).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      if (violations.length > 0) {
        step += ` (${colorScheme}: ${violations.map(({ id }) => id).join(', ')})`;
        throw new Error();
      }
    }
    const missing = await touchPage.goto(new URL('/de/posts/nonexistent-browser-fixture', origin).href);
    if (missing?.status() !== 404 || missing.headers()['cache-control']?.includes('no-store') !== true) throw new Error();
    await touchPage.getByRole('heading', { name: 'Seite nicht gefunden', exact: true }).waitFor();
    await touchPage.setViewportSize({ width: 390, height: 900 });
    if (!evidenceDirectory) continue;
    for (const [screen, path, width] of [
      ['home', '/', 1440], ['archive', '/posts', 768], ['article', '/de/posts/deutscher-beitrag', 390],
      ['page', '/pages/browser-fixture-page', 1440],
      ['covered-article', '/posts/cover-fixture', 1440], ['empty', '/de/posts?category=fixture-empty', 390],
      ['mobile-home', '/', 390], ['not-found', '/de/posts/nonexistent-browser-fixture', 390],
    ]) {
      await touchPage.setViewportSize({ width, height: 900 });
      for (const mode of ['light', 'dark']) {
        await touchPage.emulateMedia({ colorScheme: mode });
        const response = await touchPage.goto(new URL(path, origin).href);
        if (response?.status() !== (screen === 'not-found' ? 404 : 200)) throw new Error();
        if (screen === 'mobile-home') await touchPage.locator('.mobile-navigation summary').tap();
        await touchPage.screenshot({
          path: join(evidenceDirectory, `${id}-${screen}-${width}-${mode}.png`), fullPage: true,
        });
        samples.push({ theme: id, screen, width, mode, ...(await touchPage.evaluate(() => {
          const [nav] = performance.getEntriesByType('navigation');
          const resources = performance.getEntriesByType('resource');
          return {
            elapsedMilliseconds: Math.round(nav.duration),
            htmlBodyBytes: nav.encodedBodySize,
            stylesheetBodyBytes: resources.filter((entry) => entry.initiatorType === 'link')
              .reduce((sum, entry) => sum + entry.encodedBodySize, 0),
          };
        })) });
      }
    }
    await touchPage.setViewportSize({ width: 390, height: 900 });
  }
  if (evidenceDirectory) {
    writeFileSync(join(evidenceDirectory, 'measurements.json'), JSON.stringify(samples, null, 2));
  }
  await touchVisitor.close();
  await anonymousLogin.close();
  await ownerDashboard.close();
  step = 'create and verify an encrypted native backup';
  await screen('backups');
  const backups = page.getByRole('region', { name: 'Site backups', exact: true });
  await backups.getByRole('button', { name: 'Manage backups', exact: true }).click();
  await backups.getByRole('button', { name: 'Create backup', exact: true }).click();
  await backups.getByText('Backup created and verified.', { exact: true }).waitFor();
  const snapshotDownload = page.waitForEvent('download');
  await backups.getByRole('link', { name: /Download backup/ }).click();
  const snapshot = await snapshotDownload;
  const snapshotFile = readFileSync(await snapshot.path());
  if (!snapshot.suggestedFilename().endsWith('.dusk') || snapshotFile.includes(Buffer.from('Fixture Studio'))) {
    throw new Error();
  }
  await backups.getByRole('button', { name: 'Verify backup', exact: true }).click();
  await backups.getByText(/Verified [1-9][0-9]* database records and [1-9][0-9]* media files/).waitFor();
  step = 'restore verified site content and settings through the browser';
  await screen('appearance');
  await identity.getByRole('textbox', { name: 'Website name', exact: true }).fill('After backup');
  await identity.getByRole('button', { name: 'Save website appearance', exact: true }).click();
  await identity.getByText('Website appearance saved.', { exact: true }).waitFor();
  page.once('dialog', (dialog) => void dialog.accept());
  await screen('posts');
  await page.getByRole('button', { name: 'Move to trash Cover fixture article', exact: true }).click();
  await activeScreen.getByText('Page moved to the trash.', { exact: true }).waitFor();
  if ((await publicTheme.goto(new URL('/posts/cover-fixture', origin).href))?.status() !== 404) throw new Error();
  step = 'confirm the changed public identity before opening recovery';
  await publicTheme.goto(new URL('/', origin).href);
  await publicTheme.getByRole('link', { name: 'After backup', exact: true }).waitFor();
  await screen('backups');
  await backups.getByRole('button', { name: 'Restore backup', exact: true }).click();
  const credentialForm = backups.getByRole('form', { name: 'Restore backup', exact: true });
  async function submitRestore(accept) {
    await credentialForm.getByLabel('Email', { exact: true }).fill('owner@example.test');
    await credentialForm.getByLabel('Current password', { exact: true }).fill('discardable-fixture-owner-password');
    page.once('dialog', (dialog) => void (accept ? dialog.accept() : dialog.dismiss()));
    await credentialForm.getByRole('button', { name: 'Restore backup', exact: true }).click();
  }
  step = 'cancel the first restore without modifying the website';
  await screen('backups');
  await submitRestore(false);
  await publicTheme.reload();
  await publicTheme.getByRole('link', { name: 'After backup', exact: true }).waitFor();
  step = 'submit the confirmed owner restore';
  const restoreResult = page.waitForResponse((response) =>
    response.request().method() === 'POST' && new URL(response.url()).pathname === '/admin/backups');
  await submitRestore(true);
  const restoreStatus = (await restoreResult).status();
  if (restoreStatus !== 200) { step += ` (HTTP ${restoreStatus})`; throw new Error(); }
  await backups.getByText('Site restored. A recovery point is available.', { exact: true }).waitFor();
  step = 'check the restored public identity, content and cover';
  await publicTheme.reload();
  await publicTheme.getByRole('link', { name: 'Fixture Studio', exact: true }).waitFor();
  await publicTheme.goto(new URL('/posts/cover-fixture', origin).href);
  await publicTheme.locator('.story-cover img').waitFor();
  step = 'prepare a downloaded backup with its separately saved recovery key';
  await backups.getByRole('button', { name: 'Download recovery key', exact: true }).click();
  const keyForm = backups.getByRole('form', { name: 'Download recovery key', exact: true });
  await keyForm.getByLabel('Email', { exact: true }).fill('owner@example.test');
  await keyForm.getByLabel('Current password', { exact: true }).fill('discardable-fixture-owner-password');
  const keyDownload = page.waitForEvent('download');
  await keyForm.getByRole('button', { name: 'Download recovery key', exact: true }).click();
  const savedKey = await keyDownload;
  const savedKeyBytes = readFileSync(await savedKey.path());
  if (savedKey.suggestedFilename() !== 'dusk-restore.key' || savedKeyBytes.length !== 32) throw new Error();
  await backups.getByText('Prepare recovery from an offline backup', { exact: true }).click();
  const portable = backups.locator('details[open]').filter({
    has: page.getByRole('button', { name: 'Verify for this installation', exact: true }),
  });
  await portable.getByLabel('Upload encrypted backup', { exact: true }).setInputFiles({
    name: snapshot.suggestedFilename(), mimeType: 'application/octet-stream', buffer: snapshotFile,
  });
  await portable.getByLabel('Recovery key file', { exact: true }).setInputFiles({
    name: 'dusk-restore.key', mimeType: 'application/octet-stream', buffer: savedKeyBytes,
  });
  await portable.getByRole('button', { name: 'Verify for this installation', exact: true }).click();
  await backups.getByText('Backup uploaded and verified.', { exact: true }).waitFor();
  await publicTheme.reload();
  await publicTheme.locator('.story-cover img').waitFor();
  await previewPage.close();
  await publicTheme.close();
  step = 'import reviewed WordPress pages and posts as native drafts';
  await collection('pages');
  const wxrSummary = activeScreen.getByText('Check a WordPress export', { exact: true });
  if ((await wxrSummary.locator('xpath=..').getAttribute('open')) === null) {
    await wxrSummary.click();
  }
  const wxr = entries => '<rss xmlns:wp="http://wordpress.org/export/1.2/"' +
    ' xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><wp:wxr_version>1.2</wp:wxr_version>' +
    entries.map(({title,slug,type,featured}) => '<item><title>' + title + '</title><wp:post_name>' + slug +
      '</wp:post_name><wp:post_type>' + type + '</wp:post_type><wp:status>publish</wp:status>' +
      '<content:encoded><![CDATA[<p>Text imported as a native block.</p>]]></content:encoded>' +
      (featured ? '<wp:postmeta><wp:meta_key>_thumbnail_id</wp:meta_key><wp:meta_value>501</wp:meta_value></wp:postmeta>' : '') +
      '</item>').join('') +
    (entries.some(item => item.featured) ? '<item><wp:post_id>501</wp:post_id><wp:post_type>attachment</wp:post_type>' +
      '<wp:attachment_url>https://unreachable.invalid/original.png</wp:attachment_url></item>' : '') +
    '</channel></rss>';
  const importFile = activeScreen.getByLabel('WordPress export (XML)', { exact: true });
  async function reviewFile(entries) {
    await importFile.setInputFiles({name:'reviewed-wordpress.xml',mimeType:'application/xml',buffer:Buffer.from(wxr(entries))});
    await activeScreen.getByRole('button', { name: 'Check export', exact: true }).click();
    await activeScreen.getByRole('button', { name: 'Import WordPress drafts', exact: true }).waitFor();
  }
  const sourcePage = {title:'Imported WXR page',slug:'imported-wxr-page',type:'page'};
  const sourcePost = {title:'Imported WXR post',slug:'imported-wxr-post',type:'post',featured:true};
  await reviewFile([sourcePage, sourcePost]);
  const refusedDifferent = await page.evaluate(async (source) => {
    const { csrf } = await (await fetch('/admin/pages')).json();
    return (await fetch('/admin/pages/wordpress-import', {
      method:'POST', headers:{'Content-Type':'application/xml','X-Dusk-CSRF':csrf}, body:source,
    })).status;
  }, wxr([sourcePost]));
  assert.equal(refusedDifferent,409);
  const coverAssessmentDownload = page.waitForEvent('download');
  await activeScreen.getByRole('link', { name: 'Download assessment (JSON)', exact: true }).click();
  const assessmentReport = JSON.parse(readFileSync(await (await coverAssessmentDownload).path(), 'utf8'));
  assert.equal(assessmentReport.attachments, 1);
  assert(!('coverCandidates' in assessmentReport), 'The download contains aggregate counts only.');
  const missingMedia = await page.evaluate(async (source) => {
    const { csrf } = await (await fetch('/admin/pages')).json();
    const response = await fetch('/admin/pages/wordpress-import', {
      method:'POST', headers:{
        'Content-Type':'application/xml','X-Dusk-CSRF':csrf,
        'X-Dusk-WXR-Covers':'[[1,"00000000-0000-7000-8000-000000000001"]]',
      }, body:source,
    });
    const listing = await (await fetch('/admin/pages')).json();
    return { status: response.status, partial: listing.pages.some(item => item.slug === 'imported-wxr-page') };
  }, wxr([sourcePage, sourcePost]));
  assert.deepEqual(missingMedia, {status:400,partial:false});
  await activeScreen.getByRole('group', { name: 'WordPress featured images' })
    .getByRole('button', { name: 'Load library images', exact: true }).click();
  await activeScreen.getByRole('combobox', { name: sourcePost.title, exact: true }).selectOption(logo);
  await activeScreen.getByRole('button', { name: 'Import WordPress drafts', exact: true }).click();
  await activeScreen.getByText('Drafts imported: 2', { exact: true }).waitFor();
  const completedDownload = page.waitForEvent('download');
  await activeScreen.getByRole('link', { name: 'Download import report (JSON)', exact: true }).click();
  const completedPath = await (await completedDownload).path();
  const completedReport = JSON.parse(readFileSync(completedPath, 'utf8'));
  assert.deepEqual(completedReport, {
    reportVersion: 1, wxrVersion: '1.2', pages: 1, posts: 1, attachments: 1, skipped: 0,
    unsupportedType: 0, unsupportedStatus: 0, protectedContent: 0, layoutReview: 0,
    draftsReady: 2, manualReview: 0, imported: 2, importedPages: 1, importedPosts: 1, coversAttached: 1, locale: 'en',
  });
  const imported = await page.evaluate(async ([pageSlug,postSlug]) => {
    const result = [];
    for (const [collection,slug] of [['pages',pageSlug],['posts',postSlug]]) {
      const { pages } = await (await fetch('/admin/'+collection)).json();
      const item = pages.find(document=>document.slug===slug);
      const { draft } = await (await fetch('/admin/'+collection+'/'+item.id)).json();
      result.push({published:item.published,rendered:(await fetch('/'+collection+'/'+slug)).status,blocks:draft.blocks});
    }
    return result;
  }, [sourcePage.slug,sourcePost.slug]);
  for (const item of imported) {
    assert.equal(item.published,false);
    assert.equal(item.rendered,404);
    assert.deepEqual(item.blocks.at(-1), {type:'paragraph',value:'Text imported as a native block.',alt:''});
  }
  assert.equal(imported[0].blocks.length, 1);
  assert.deepEqual(imported[1].blocks[0], { type:'image', value:logo, alt:'Browser fixture pixel' });
  step = 'round-trip imported WordPress content through native DUSK transfer';
  const nativeDownload = page.waitForEvent('download');
  await activeScreen.getByRole('button', { name: 'Export draft Imported WXR page', exact: true }).click();
  const nativePath = await (await nativeDownload).path();
  const migratedDraft = JSON.parse(readFileSync(nativePath, 'utf8'));
  assert.equal(migratedDraft.kind, 'page');
  assert.equal(migratedDraft.title, sourcePage.title);
  assert.deepEqual(migratedDraft.blocks, [{type:'paragraph',value:'Text imported as a native block.'}]);
  const nativeTransferSummary = activeScreen.getByText('Native content transfer', { exact: true });
  if ((await nativeTransferSummary.locator('xpath=..').getAttribute('open')) === null) {
    await nativeTransferSummary.click();
  }
  await activeScreen.getByLabel('DUSK content JSON', { exact: true }).setInputFiles(nativePath);
  await activeScreen.getByLabel('New content slug', { exact: true }).fill('wxr-native-roundtrip');
  await activeScreen.getByRole('button', { name: 'Import as draft', exact: true }).click();
  await activeScreen.getByText('Content imported as a draft.', { exact: true }).waitFor();
  const roundTrip = await page.evaluate(async () => {
    const { pages } = await (await fetch('/admin/pages')).json();
    const item = pages.find(document => document.slug === 'wxr-native-roundtrip');
    const { draft } = await (await fetch('/admin/pages/' + item.id)).json();
    return { published: item.published, blocks: draft.blocks };
  });
  assert.deepEqual(roundTrip, { published: false, blocks: imported[0].blocks });
  step = 'reuse the block layout from a saved draft without changing its source';
  const opened = page.waitForResponse(response => /\/admin\/pages\/[a-f0-9-]+$/.test(new URL(response.url()).pathname));
  await activeScreen.getByRole('button', { name: 'Edit draft Imported WXR page', exact: true }).first().click();
  const openedId = new URL((await opened).url()).pathname.split('/').at(-1);
  const reuseBlocks = activeScreen.getByRole('combobox', { name: 'Reuse blocks from a saved draft', exact: true });
  const archived = await page.evaluate(async (current) => {
    const { pages } = await (await fetch('/admin/pages')).json();
    return pages.find(document => document.title === 'Imported WXR page' && document.id !== current).id;
  }, openedId);
  await reuseBlocks.selectOption(archived);
  await activeScreen.getByText('Blocks added to the current draft.', { exact: true }).waitFor();
  const reusedBlocks = activeScreen.getByLabel('Block paragraph', { exact: true });
  assert.equal(await reusedBlocks.count(), 2);
  assert.equal(await reusedBlocks.nth(1).inputValue(), 'Text imported as a native block.');
  page.once('dialog', dialog => void dialog.accept());
  await activeScreen.getByRole('button', { name: 'Cancel', exact: true }).click();
  const savedSource = await page.evaluate(async id => (await (await fetch('/admin/pages/' + id)).json()).draft, archived);
  assert.deepEqual(savedSource.blocks, imported[0].blocks);
  step = 'roll back a WordPress import when an existing slug conflicts';
  await reviewFile([{title:'Must be rolled back',slug:'wxr-rollback',type:'page'},sourcePage]);
  await activeScreen.getByRole('button', { name: 'Import WordPress drafts', exact: true }).click();
  await activeScreen.getByText(/The import created no drafts\./).waitFor();
  assert.equal(await activeScreen.getByRole('link', { name: 'Download import report (JSON)', exact: true }).count(), 0);
  const remaining = await page.evaluate(async () => (await (await fetch('/admin/pages')).json()).pages);
  assert(!remaining.some(document=>document.slug==='wxr-rollback'));
  if (adminEvidence) {
    await screen('dashboard');
    await page.getByRole('region', { name: 'Dashboard', exact: true }).waitFor();
    await page.getByText('Published pages', { exact: true }).waitFor();
    await captureAdmin('dashboard-en');
    for (const name of ['pages', 'posts', 'media', 'menus', 'themes', 'appearance', 'apps', 'seo',
      'security', 'performance', 'backups', 'users', 'settings']) {
      await screen(name);
      await page.locator('main > div:not([hidden])').waitFor();
      await captureAdmin(name + '-en');
    }
  }
  await screen('settings');
  await page.getByText('Change password', { exact: true }).click();
  await page.getByLabel('Current password').fill('discardable-fixture-owner-password');
  await page.getByLabel('New password').fill('discardable-replacement-owner-password');
  page.once('dialog', (dialog) => void dialog.accept());
  await page.getByRole('button', { name: 'Save password and sign out' }).click();
  await page.waitForURL(new URL('/admin/login', origin).href);
  await page.getByLabel('Email').fill('owner@example.test');
  await page.getByLabel('Password', { exact: true }).fill('discardable-replacement-owner-password');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForURL(new URL('/admin', origin).href);
  await screen('security');
  await page.getByRole('region', { name: 'Security activity' })
    .getByText(/New security notifications: 2$/).waitFor();
  step = 'switch an active dashboard to German and read localized security status';
  await page.locator('summary[aria-label^="Administration language"]').click();
  await page.getByRole('button', { name: 'Deutsch', exact: true }).click();
  await page.getByRole('heading', { name: 'Sicherheit', exact: true }).waitFor();
  await page.getByRole('button', { name: 'Systemprüfungen ausführen', exact: true }).click();
  await page.getByText('Erforderliche PHP-Funktionen', { exact: true }).waitFor();
  await page.getByRole('region', { name: 'Sicherheitsstatus' }).getByText('Bestanden', { exact: true }).first().waitFor();
  step = 'verify the German administration at 200% text zoom';
  const germanViewport = page.viewportSize();
  await page.setViewportSize({ width: 1440, height: 900 });
  if (!await page.evaluate(() => {
    document.body.style.zoom = '2';
    const fits = document.documentElement.scrollWidth <= window.innerWidth;
    document.body.style.removeProperty('zoom');
    return fits;
  })) throw new Error('The German security view overflows at 200% text zoom.');
  if (germanViewport) await page.setViewportSize(germanViewport);
  if (adminEvidence) {
    await screen('dashboard');
    await page.getByRole('region', { name: 'Dashboard', exact: true }).waitFor();
    await captureAdmin('dashboard-de');
    for (const name of ['pages', 'posts', 'media', 'menus', 'themes', 'appearance', 'apps', 'seo',
      'security', 'performance', 'backups', 'users', 'settings']) {
      await screen(name);
      await page.locator('main > div:not([hidden])').waitFor();
      await captureAdmin(name + '-de');
    }
    await screen('security');
  }
  await page.locator('summary[aria-label^="Sprache der Administration"]').click();
  await page.getByRole('button', { name: 'English', exact: true }).click();
  await page.getByRole('heading', { name: 'Security', exact: true }).waitFor();
  await page.locator('summary[aria-label="Account"]').click();
  await page.getByRole('button', { name: 'Sign out' }).click();
  await page.waitForURL(new URL('/admin/login', origin).href);
  step = 'switch to German and back on the actual administration login';
  await page.locator('summary[aria-label^="Administration language"]').click();
  await page.getByRole('button', { name: 'Deutsch', exact: true }).click();
  await page.getByRole('heading', { name: 'Anmelden', exact: true }).waitFor();
  if (await page.locator('html').getAttribute('lang') !== 'de') throw new Error();
  await captureAdmin('login-de');
  await page.locator('summary[aria-label^="Sprache der Administration"]').click();
  await page.getByRole('button', { name: 'English', exact: true }).click();
  await page.getByRole('heading', { name: 'Sign in', exact: true }).waitFor();
  if (await page.locator('html').getAttribute('lang') !== 'en') throw new Error();
  step = 'post-logout and installer closure';
  const admin = await page.goto(new URL('/admin', origin).href);
  if (!admin?.url().endsWith('/admin/login')) throw new Error('The admin shell allowed access after logout.');
  const replay = await page.goto(url);
  if (replay?.status() !== 404) throw new Error('The completed installer still accepted requests.');
  console.log('Chromium completed setup, owner login and logout over loopback TLS and verified that setup closed.');
} catch (failure) {
  if (process.env.DUSK_CAPTURE_FIXTURE_FAILURE === "1") console.error(String(failure).split("\n").slice(0, 7).join("\n"));
  console.error(`Chromium fixture failed during ${step}.`);
  process.exitCode = 1;
} finally {
  await browser?.close();
  proxy.close();
}
