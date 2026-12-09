import assert from 'node:assert/strict';
import { readFileSync, mkdirSync, appendFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from '@playwright/test';

const origin = 'https://demo.duskcms.org';
const fixture = JSON.parse(readFileSync('tools/demo/content/dusk/site.json', 'utf8'));
const output = process.env.DUSK_PUBLIC_TEST_EVIDENCE ?? 'dist/demo-owner-followup/screens';
mkdirSync(output, {recursive:true});
const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH});
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const paths = (kind, language) => (language === 'de' ? '/de/' : '/') + kind + 's/';
let stage = 'starting fresh browser';
let findings = [];

async function screen(page, label) {
  await page.evaluate(() => document.fonts.ready);
  await page.screenshot({path:join(output,label+'.png'),animations:'disabled'});
}
async function request(page, path, options = {}) {
  await pause(180);
  const response = await page.evaluate(async ({path,options}) => {
    const reply = await fetch(path,{cache:'no-store',...options});
    return {status:reply.status, type:reply.headers.get('content-type'), text:await reply.text()};
  },{path,options});
  return response;
}
async function api(page,path) {
  const reply=await request(page,path);
  assert.equal(reply.status,200);
  return JSON.parse(reply.text);
}
async function start(page, empty) {
  const polish = process.env.DUSK_EXPECT_PROFILE_NAMES === '1';
  const german = !empty;
  const landing = german ? '/de/' : '/';
  assert.equal((await page.goto(origin+landing)).status(),200);
  assert.equal(await page.locator('form[data-provision]').count(),2);
  assert.equal(await page.getByRole('heading',{name:/Continue your demo|Deine Demo fortsetzen|fortsetzen|continue/i}).count(),0);
  const profile = empty ? 'empty' : 'dusk';
  const readyResponse = page.waitForResponse(item=>item.request().method()==='POST'
    && new URL(item.url()).pathname===landing+'start');
  const label = empty ? /Start an empty demo/i : /Interaktive Demo starten|Produktdemo starten/i;
  const button = page.getByRole('button',{name:label});
  assert.equal(await button.locator('xpath=ancestor::form').locator('[name="profile"]').inputValue(),profile);
  await button.click();
  const response = await readyResponse;
  assert.equal(response.status(),201);
  const website = page.getByRole('link',{name:german ? 'Website besuchen' : 'Visit website',exact:true});
  await website.waitFor();
  const url = new URL(await website.getAttribute('href'));
  const dashboard = new URL(await page.getByRole('link',{
    name:german?'Dashboard öffnen':'Open dashboard',exact:true}).getAttribute('href'));
  assert.equal(url.origin,dashboard.origin);
  const match = /^([a-f0-9]{32})\.demo\.duskcms\.org$/.exec(url.hostname);
  assert(match);
  if (process.env.DUSK_PUBLIC_TEST_LEASES) appendFileSync(process.env.DUSK_PUBLIC_TEST_LEASES,match[1]+'\n',{mode:0o600});
  if (polish) {
    await page.getByText(german?'DUSK-Produktdemo':'Empty installation',{exact:true}).waitFor();
  }
  await screen(page,german?'01-ready-product-de':'05-ready-empty-en');
  const credentials = await page.locator('details.credentials code').allTextContents();
  assert.equal(credentials.length,2);
  await website.click();
  await page.waitForURL(url.href);
  return {url,dashboard,credentials};
}
async function signIn(page, demo) {
  await page.goto(demo.dashboard.href);
  const instant = page.getByRole('button',{name:/instant demo login|direkt zur demo/i});
  try { await instant.waitFor({timeout:3000}); await instant.click(); }
  catch {
    await page.getByLabel(/^(Email|E-Mail-Adresse)$/).fill(demo.credentials[0]);
    await page.getByLabel(/^(Password|Passwort)$/).fill(demo.credentials[1]);
    await page.getByRole('button',{name:/^(Sign in|Anmelden)$/}).click();
  }
  await page.waitForURL(demo.url.origin+'/admin');
  await page.locator('.dashboard-cards').waitFor();
}
try {
  const visitor = await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900}});
  assert.equal((await visitor.cookies()).length,0);
  const product = await visitor.newPage();
  stage = 'populated German start and Website click';
  const instance = await start(product,false);
  assert.equal(await product.locator('html').getAttribute('lang'),'de');
  await product.getByRole('heading',{name:/Deine Website.*Deine Daten.*Deine Freiheit/i}).waitFor();
  await product.locator('.product-visual img').evaluate(image=>image.decode());
  await screen(product,'02-product-de-desktop');
  const language = product.locator('.product-tools a[hreflang="en"]');
  await language.click();
  await product.getByRole('heading',{name:/Your website.*Your data.*Your freedom/i}).waitFor();
  assert.equal(await product.locator('html').getAttribute('lang'),'en');
  await product.setViewportSize({width:390,height:900});
  await screen(product,'03-product-en-phone');
  await product.setViewportSize({width:1440,height:900});

  stage = 'seeded native administration';
  await signIn(product,instance);
  await screen(product,'04-product-dashboard');
  const overview=await api(product,'/admin/overview');
  assert.deepEqual(overview,{pages:38,posts:2});
  const identity=await api(product,'/admin/site-identity');
  assert.equal(identity.appearance.layout,'product');
  assert.equal(identity.appearance.name,fixture.name);
  const media=await api(product,'/admin/media');
  assert.equal(media.media.length,2*Object.keys(fixture.images).length+1);
  assert(media.media.some(item=>item.id===identity.appearance.logo));
  const menu=await api(product,'/admin/navigation');
  assert.equal(menu.selected.length,fixture.documents.filter(item=>item.menu ?? item.kind==='page').length);
  const uniqueImages=new Set();
  for (const locale of ['de','en']) {
    for (const kind of ['page','post']) {
      stage=locale+' '+kind+' native drafts';
      const collection=kind+'s';
      const expected=fixture.documents.filter(item=>item.kind===kind);
      const adminRoot='/admin/'+collection;
      const records=[];
      let before;
      do {
        const query = new URLSearchParams({locale});
        if(before) query.set('before',before);
        const result=await api(product,adminRoot+'?'+query);
        records.push(...result.pages);
        before=result.before;
      } while (before && records.length < 100);
      assert.equal(records.length,expected.length);
      for (const item of expected) {
        const document=item[locale];
        stage=locale+' '+kind+' '+document.slug;
        const record=records.find(page=>page.slug===document.slug);
        assert(record?.published);
        const editor=await api(product,adminRoot+'/'+record.id+'?locale='+locale);
        assert.equal(editor.draft.title,document.title);
        assert.equal(editor.draft.blocks.length,document.blocks.length);
        for (const [index,block] of document.blocks.entries()) {
          const actual=editor.draft.blocks[index];
          assert.equal(actual.type,block.type);
          if(block.type==='image') {
            assert.equal(media.media.find(image=>image.id===actual.value)?.alt, fixture.images[block.value][locale]);
            uniqueImages.add(actual.value);
          } else {
            assert.equal(actual.value.trim(),block.value.trim());
          }
        }
        const path=paths(kind,locale)+document.slug;
        const publicPage=await request(product,path);
        assert.equal(publicPage.status,200);
        const view=await product.evaluate(({html,path})=>{
          const parsed=new DOMParser().parseFromString(html,'text/html');
          return {
            locale:parsed.documentElement.lang,
            canonical:parsed.querySelector('link[rel="canonical"]')?.getAttribute('href') ?? path,
            title:parsed.querySelector('h1')?.textContent?.trim(),
            menu:parsed.querySelectorAll('.product-menu nav a').length,
          };
        },{html:publicPage.text,path});
        assert.equal(view.locale,locale);
        assert(view.title && view.menu>0);
        assert.equal(new URL(view.canonical,instance.url.origin).origin,instance.url.origin);
      }
    }
  }
  assert(uniqueImages.size > 0);
  for(const item of media.media) {
    stage='seeded images are accessible from the native library';
    const response=await product.request.get(instance.url.origin+'/admin/media/'+item.id);
    assert.equal(response.status(),200);
    assert.match(response.headers()['content-type'],/^image\//);
    assert((await response.body()).length>0);
  }
  stage='private reference content is actually editable';
  await product.goto(instance.url.origin+'/admin#/pages');
  await product.getByRole('button',{name:/Manage pages|Seiten verwalten/}).click();
  await product.getByRole('button',{name:/Edit draft Home|Entwurf bearbeiten Home/}).click();
  await product.getByLabel(/Display heading|Anzeigeüberschrift/).fill('Public browser follow-up fixture.');
  await product.getByRole('button',{name:/Save draft|Entwurf speichern/}).click();
  await product.getByText(/^(Draft saved\.|Entwurf gespeichert\.)$/).waitFor();
  await product.getByRole('button',{name:/^Publish Home$|^Home veröffentlichen$/}).click();
  await product.getByText(/^(Page published\.|Seite veröffentlicht\.)$/).waitFor();
  await product.goto(instance.url.origin+'/');
  await product.getByRole('heading',{name:'Public browser follow-up fixture.',exact:true}).waitFor();
  const shared = await browser.newPage();
  await shared.goto('https://preview-dusk.demo.duskcms.org/');
  await shared.getByRole('heading',{name:/Your website.*Your data.*Your freedom/i}).waitFor();

  if (process.env.DUSK_VERIFY_NATIVE_WRITES === '1') {
    await product.goto(instance.url.origin+'/admin');
    const write = async (path, csrf, data) => (await request(product,path,{
      method:'POST',headers:{'Content-Type':'application/json','X-Dusk-CSRF':csrf},body:JSON.stringify(data),
    })).status;
    for (const locale of ['en','de']) {
      stage='actual '+locale+' post edit and publication';
      const listing = await api(product,'/admin/posts?locale='+locale);
      const article = listing.pages.find(post=>post.slug==='news');
      assert(article);
      const path='/admin/posts/'+article.id;
      const {draft,csrf}=await api(product,path+'?locale='+locale);
      const title=locale==='en'?'External news editing fixture':'Externer Bearbeitungstest für Nachrichten';
      assert.equal(await write(path+'?locale='+locale,csrf,{
        revision:draft.revision,title,body:draft.body,
        blocks:draft.blocks.map(({type,value})=>({type,value})),
        seo:draft.seo,category:draft.category,tags:draft.tags.join(', '),
      }),204);
      const changed = await api(product,path+'?locale='+locale);
      assert.equal(await write(path+'/publish?locale='+locale,changed.csrf,{revision:changed.draft.revision}),204);
      const view=await request(product,paths('post',locale)+'news');
      assert.equal(view.status,200);
      assert(view.text.includes(title));
    }
    stage='actual menu order save';
    const currentMenu=await api(product,'/admin/navigation');
    const items=[...currentMenu.selected];
    [items[0],items[1]]=[items[1],items[0]];
    assert.equal(await write('/admin/navigation',currentMenu.csrf,{revision:currentMenu.revision,items}),204);
    assert.deepEqual((await api(product,'/admin/navigation')).selected,items);
    stage='actual image upload and native website appearance save';
    const existingMedia=await api(product,'/admin/media');
    const uploaded = await product.evaluate(async csrf => {
      const current = await fetch('/site-logo');
      const data = new FormData();
      data.set('image',new File([await current.blob()],'external-fixture.webp',{type:'image/webp'}));
      data.set('alt','External demo image fixture');
      const created = await fetch('/admin/media',{method:'POST',headers:{'X-Dusk-CSRF':csrf},body:data});
      return created.status;
    },existingMedia.csrf);
    assert.equal(uploaded,201);
    const uploadedMedia=(await api(product,'/admin/media')).media.find(image=>image.alt==='External demo image fixture');
    assert(uploadedMedia);
    const currentIdentity=await api(product,'/admin/site-identity');
    assert.equal(await write('/admin/site-identity',currentIdentity.csrf,{
      revision:currentIdentity.revision,appearance:{...currentIdentity.appearance,logo:uploadedMedia.id,name:'External editing fixture'},
    }),204);
    const savedIdentity=await api(product,'/admin/site-identity');
    assert.equal(savedIdentity.appearance.logo,uploadedMedia.id);
    await product.goto(instance.url.origin+'/');
    await product.locator('.product-brand').filter({hasText:'External editing fixture'}).waitFor();
    await product.locator('.product-brand img').evaluate(image=>image.decode());
    console.log('External Chromium saved and published native posts in both languages, changed the menu order, uploaded a local media asset, and applied the new logo and site identity on the isolated tenant.');
  } else {
  stage='independent English empty setup';
  const second=await browser.newContext({locale:'en-US',viewport:{width:1440,height:900}});
  assert.equal((await second.cookies()).length,0);
  const empty=await second.newPage();
  const blank=await start(empty,true);
  assert.notEqual(blank.url.origin,instance.url.origin);
  await empty.getByText('No posts have been published.',{exact:false}).waitFor();
  assert.equal(await empty.locator('.product-visual').count(),0);
  assert.equal(await empty.locator('img[src="/site-logo"]').count(),0);
  await screen(empty,'06-empty-home');
  await signIn(empty,blank);
  assert.deepEqual(await api(empty,'/admin/overview'),{pages:0,posts:0});
  assert.equal((await api(empty,'/admin/media')).media.length,0);
  assert.equal((await api(empty,'/admin/navigation')).selected.length,0);

  stage='existing empty browser requesting a product demo';
  await empty.goto(origin+'/');
  const productButton = empty.getByRole('button',{name:/^(Start interactive demo|Start the product demo)$/i});
  if (process.env.DUSK_EXPECT_PROFILE_NAMES === '1') {
    assert.equal(await productButton.count(),0);
    await empty.getByText('Your empty installation is active.',{exact:true}).waitFor();
    assert.equal(await empty.getByRole('link',{name:'View website',exact:true}).getAttribute('href'),
      'https://preview-dusk.demo.duskcms.org/');
    await empty.getByRole('button',{name:'Visit website',exact:true}).click();
    await empty.waitForURL(blank.url.href);
    await empty.getByText('No posts have been published.',{exact:false}).waitFor();
  } else {
    assert.equal(await productButton.count(),1);
    const started = empty.waitForResponse(response=>response.request().method()==='POST'
      && new URL(response.url()).pathname==='/start');
    await productButton.click();
    assert.equal((await started).status(),303);
    await empty.getByRole('heading',{name:'Continue your demo',exact:true}).waitFor();
    await empty.getByRole('button',{name:'Visit website',exact:true}).click();
    await empty.waitForURL(blank.url.href);
    await empty.getByText('No posts have been published.',{exact:false}).waitFor();
    findings.push('Confirmed ambiguous continuation: a populated start from a browser with an existing empty instance returned to its empty website.');
  }
  console.log('External Chromium verified 80 published pages/post translations, 80 native drafts, '+media.media.length
    +' images, '+menu.selected.length+' menu entries, genuine published editing and a separate empty installation.');
  for(const finding of findings) console.log(finding);
  }
} catch(error) {
  const detail = Number.isInteger(error.actual) ? ' status/count='+error.actual+' expected='+error.expected : '';
  console.error(stage+' failed ('+error.name+')'+detail);
  process.exitCode=1;
} finally {
  await browser.close();
}
