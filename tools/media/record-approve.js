/** Records the merchant approving a payment reference from their dashboard. */
const puppeteer = require('puppeteer-core');
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const CHROME = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const BASE = process.env.APP_URL || 'http://localhost:8787';
const APP = process.env.APP_ROOT || path.resolve(__dirname, '..', '..');
const OUT = process.argv[2] || './frames-approve';

fs.rmSync(OUT, { recursive: true, force: true });
fs.mkdirSync(OUT, { recursive: true });

const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  const seeded = execSync(`php ${path.join(__dirname, 'seed-reference.php')} ${APP}`, { encoding: 'utf8' }).trim();
  console.log('  waiting reference:', seeded);

  const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: 'new',
    defaultViewport: { width: 1180, height: 820, deviceScaleFactor: 1 },
    args: ['--hide-scrollbars'],
  });

  const page = await browser.newPage();

  await page.goto(BASE + '/login', { waitUntil: 'networkidle2' });
  await page.type('#email', process.env.DEMO_EMAIL || 'owner@chaipoint.test');
  await page.type('#password', process.env.DEMO_PASSWORD || 'demo-password-123');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click('button[type="submit"]')]);

  await page.goto(BASE + '/dashboard', { waitUntil: 'networkidle2' });
  await sleep(700);

  const client = await page.createCDPSession();
  const frames = [];

  client.on('Page.screencastFrame', async ({ data, sessionId, metadata }) => {
    const file = path.join(OUT, `f${String(frames.length).padStart(5, '0')}.jpg`);
    fs.writeFileSync(file, Buffer.from(data, 'base64'));
    frames.push({ file, t: metadata.timestamp });
    try { await client.send('Page.screencastFrameAck', { sessionId }); } catch (e) {}
  });

  await client.send('Page.startScreencast', { format: 'jpeg', quality: 92, everyNthFrame: 1 });

  await sleep(2200);
  console.log('  hovering approve');
  await page.hover('button.btn-ok');
  await sleep(900);

  console.log('  approving');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2' }),
    page.click('button.btn-ok'),
  ]);

  await sleep(3800);

  await client.send('Page.stopScreencast');
  await browser.close();

  const lines = [];
  for (let i = 0; i < frames.length; i++) {
    const next = frames[i + 1];
    const duration = next ? Math.max(0.02, Math.min(1.5, next.t - frames[i].t)) : 0.5;
    lines.push(`file '${path.basename(frames[i].file)}'`);
    lines.push(`duration ${duration.toFixed(3)}`);
  }
  lines.push(`file '${path.basename(frames[frames.length - 1].file)}'`);
  fs.writeFileSync(path.join(OUT, 'frames.txt'), lines.join('\n') + '\n');

  const seconds = frames.length ? frames[frames.length - 1].t - frames[0].t : 0;
  console.log(`\n${frames.length} frames over ${seconds.toFixed(1)}s`);
})().catch(e => { console.error('FAILED:', e.message); process.exit(1); });
