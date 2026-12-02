/**
 * Records the end-to-end payment flow as timestamped frames, using Chrome's
 * screencast so the capture never fights with the page interactions.
 */
const puppeteer = require('puppeteer-core');
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const CHROME = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const MERCHANT = process.env.MERCHANT_URL || 'http://localhost:8898/';
const APP = process.env.APP_ROOT || path.resolve(__dirname, '..', '..');
const OUT = process.argv[2] || './frames';

fs.rmSync(OUT, { recursive: true, force: true });
fs.mkdirSync(OUT, { recursive: true });

const sleep = ms => new Promise(r => setTimeout(r, ms));

function approveLatestReference() {
  const out = execSync(`php ${path.join(__dirname, 'approve-latest-reference.php')} ${APP}`, { encoding: 'utf8' });
  console.log('  ' + out.trim());
}

(async () => {
  const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: 'new',
    defaultViewport: { width: 1120, height: 960, deviceScaleFactor: 1 },
    args: ['--hide-scrollbars'],
  });

  const page = await browser.newPage();
  await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'no-preference' }]);
  await page.goto(MERCHANT, { waitUntil: 'networkidle2' });
  await sleep(600);

  // ---- start recording ------------------------------------------------
  const client = await page.createCDPSession();
  const frames = [];

  client.on('Page.screencastFrame', async ({ data, sessionId, metadata }) => {
    const file = path.join(OUT, `f${String(frames.length).padStart(5, '0')}.jpg`);
    fs.writeFileSync(file, Buffer.from(data, 'base64'));
    frames.push({ file, t: metadata.timestamp });
    try { await client.send('Page.screencastFrameAck', { sessionId }); } catch (e) {}
  });

  await client.send('Page.startScreencast', { format: 'jpeg', quality: 92, everyNthFrame: 1 });

  const step = async (label, ms) => { console.log('  ' + label); await sleep(ms); };

  await step('merchant page', 1400);

  // ---- buyer starts the payment ---------------------------------------
  await page.hover('#pay');
  await step('hover pay button', 500);
  await page.click('#pay');
  await step('popup opening', 2600);

  // ---- inside the popup -----------------------------------------------
  const frame = page.frames().find(f => f.url().includes('/pay/'));
  if (!frame) throw new Error('checkout iframe never appeared');

  await step('QR on screen', 2200);

  // Scroll the popup down to the reference field, the way a buyer would.
  await frame.evaluate(() => {
    const form = document.getElementById('reference-form');
    if (form) form.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  await step('scroll to the reference field', 1600);

  // A fresh reference each run: a UTR can only ever be claimed once.
  const utr = String(Math.floor(100000000000 + Math.random() * 899999999999));
  await frame.click('#utr');
  await frame.type('#utr', utr, { delay: 85 });
  await step('typed the reference ' + utr, 900);

  await frame.click('#reference-submit');
  await step('submitted', 2400);

  // ---- the merchant approves, off camera ------------------------------
  console.log('  (merchant approves from their dashboard)');
  approveLatestReference();

  await step('waiting for the page to notice', 4000);
  await step('confirmed on the merchant page', 4200);

  await client.send('Page.stopScreencast');
  await browser.close();

  // ---- write a concat list with real durations ------------------------
  const lines = [];
  for (let i = 0; i < frames.length; i++) {
    const next = frames[i + 1];
    const duration = next ? Math.max(0.02, Math.min(1.5, next.t - frames[i].t)) : 0.4;
    lines.push(`file '${path.basename(frames[i].file)}'`);
    lines.push(`duration ${duration.toFixed(3)}`);
  }
  lines.push(`file '${path.basename(frames[frames.length - 1].file)}'`);
  fs.writeFileSync(path.join(OUT, 'frames.txt'), lines.join('\n') + '\n');

  const seconds = frames.length ? (frames[frames.length - 1].t - frames[0].t) : 0;
  console.log(`\n${frames.length} frames over ${seconds.toFixed(1)}s -> ${OUT}/frames.txt`);
})().catch(e => { console.error('FAILED:', e.message); process.exit(1); });
