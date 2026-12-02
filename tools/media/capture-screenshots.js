/**
 * Re-captures every screenshot used in the README.
 *
 * Needs Node and a local Chrome. Nothing here is part of the application; it
 * exists so the screenshots can be refreshed when the interface changes.
 *
 *   npm install puppeteer-core
 *   php bin/selfupi demo:seed
 *   php bin/selfupi serve 8787
 *   node tools/media/capture-screenshots.js ./out
 *
 * Then downscale and convert (keeps the repo small):
 *   for f in out/*.png; do
 *     sips -Z 1600 "$f" --out "web/$(basename "$f")"
 *     cwebp -q 84 -m 6 "web/$(basename "$f")" -o "docs/screenshots/$(basename "${f%.png}").webp"
 *   done
 */
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const path = require('path');

const CHROME = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const BASE = process.env.APP_URL || 'http://localhost:8787';
const EMAIL = process.env.DEMO_EMAIL || 'owner@chaipoint.test';
const PASSWORD = process.env.DEMO_PASSWORD || 'demo-password-123';
const OUT = process.argv[2] || './screenshots-out';

fs.mkdirSync(OUT, { recursive: true });

const DESKTOP = { width: 1440, height: 900, deviceScaleFactor: 2 };
const TALL = { width: 1440, height: 1180, deviceScaleFactor: 2 };
const PHONE = { width: 414, height: 896, deviceScaleFactor: 3, isMobile: true, hasTouch: true };

const sleep = ms => new Promise(r => setTimeout(r, ms));

async function shoot(page, name, { url, viewport, dark = false, fullPage = false, fit = false }) {
  await page.setViewport(viewport);
  await page.emulateMediaFeatures([
    { name: 'prefers-color-scheme', value: dark ? 'dark' : 'light' },
    { name: 'prefers-reduced-motion', value: 'reduce' },
  ]);

  await page.goto(BASE + url, { waitUntil: 'networkidle2' });
  await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
  await sleep(900);

  if (fit) {
    // Trim the blank space under the content rather than shipping a tall,
    // mostly-empty image.
    const height = await page.evaluate(() => {
      const main = document.querySelector('.content') || document.querySelector('main') || document.body;
      return Math.ceil(Math.max(main.getBoundingClientRect().bottom + window.scrollY + 26, 420));
    });
    await page.setViewport({ ...viewport, height: Math.min(height, 2400) });
    await sleep(250);
  }

  const file = path.join(OUT, name + '.png');
  await page.screenshot({ path: file, fullPage });
  console.log(`  ${name}.png  ${Math.round(fs.statSync(file).size / 1024)} KB`);
}

(async () => {
  const browser = await puppeteer.launch({ executablePath: CHROME, headless: 'new', args: ['--hide-scrollbars'] });

  // Pick a pending and a paid order to photograph.
  const probe = await browser.newPage();
  await probe.goto(BASE + '/health', { waitUntil: 'networkidle2' });
  await probe.close();

  const orders = JSON.parse(process.env.ORDERS || '{}');

  if (!orders.pending || !orders.paid) {
    console.error('Set ORDERS={"pending":"ORD…","paid":"ORD…"} — pick two from the passbook.');
    process.exit(1);
  }

  const guest = await browser.createBrowserContext();
  const anon = await guest.newPage();

  await shoot(anon, 'landing', { fit: true, url: '/', viewport: TALL });
  await shoot(anon, 'docs', { fit: true, url: '/docs', viewport: DESKTOP });
  await shoot(anon, 'checkout', { fit: true, url: `/pay/${orders.pending}`, viewport: { ...DESKTOP, height: 1000 } });
  await shoot(anon, 'checkout-paid', { fit: true, url: `/pay/${orders.paid}`, viewport: { ...DESKTOP, height: 640 } });
  await shoot(anon, 'checkout-dark-mobile', { url: `/pay/${orders.pending}`, viewport: PHONE, dark: true, fullPage: true });
  await guest.close();

  const page = await browser.newPage();
  await page.setViewport(DESKTOP);
  await page.goto(BASE + '/login', { waitUntil: 'networkidle2' });
  await page.type('#email', EMAIL);
  await page.type('#password', PASSWORD);
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click('button[type="submit"]')]);

  await shoot(page, 'dashboard', { fit: true, url: '/dashboard', viewport: TALL });
  await shoot(page, 'dashboard-dark', { fit: true, url: '/dashboard', viewport: TALL, dark: true });
  await shoot(page, 'passbook', { fit: true, url: '/orders', viewport: DESKTOP });
  await shoot(page, 'order', { fit: true, url: `/orders/${orders.paid}`, viewport: TALL });
  await shoot(page, 'api-keys', { fit: true, url: '/api-keys', viewport: TALL });
  await shoot(page, 'settings', { fit: true, url: '/settings', viewport: DESKTOP });
  await shoot(page, 'admin-dark', { fit: true, url: '/admin', viewport: DESKTOP, dark: true });
  await shoot(page, 'admin-transactions', { fit: true, url: '/admin/transactions', viewport: DESKTOP });

  await browser.close();
  console.log('done');
})().catch(e => { console.error('FAILED:', e.message); process.exit(1); });
