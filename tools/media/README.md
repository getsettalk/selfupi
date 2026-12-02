# Media tools

Scripts that regenerate the screenshots and GIFs in the README. **None of this
is part of the application** — SelfUPI itself still has zero dependencies. These
only exist so the pictures can be refreshed when the interface changes.

## What you need

- Node 18+ and `npm install puppeteer-core` (it drives a Chrome you already have)
- `ffmpeg` and `cwebp` for encoding
- A running SelfUPI with demo data

```bash
php bin/selfupi demo:seed
php bin/selfupi serve 8787
```

Set `CHROME` if your Chrome is somewhere unusual, and `APP_URL`, `DEMO_EMAIL`,
`DEMO_PASSWORD` if they differ from the defaults in each script.

## Screenshots

```bash
ORDERS='{"pending":"ORD…","paid":"ORD…"}' node tools/media/capture-screenshots.js ./out
```

Pick the two order ids from your passbook. Then downscale and convert — the
WebP files are about a tenth of the size of the raw 2x PNGs:

```bash
mkdir -p web
for f in out/*.png; do
  name=$(basename "${f%.png}")
  width=1600; [ "$name" = "checkout-dark-mobile" ] && width=520
  sips -Z $width "$f" --out "web/$name.png" >/dev/null
  cwebp -quiet -q 84 -m 6 "web/$name.png" -o "docs/screenshots/$name.webp"
done
```

## The demo GIFs

Both record a real payment against a running install — nothing is staged or
edited afterwards.

`record-checkout.js` drives the buyer's side and needs the example merchant
site running too:

```bash
SELFUPI_URL=http://localhost:8787 SELFUPI_KEY=supi_live_… \
  php -S localhost:8898 -t examples/php-merchant &

node tools/media/record-checkout.js ./frames
```

It opens the shop page, clicks Pay, scrolls the popup, types a fresh reference,
submits it, approves it as the merchant would (via
`approve-latest-reference.php`, standing in for the dashboard click), and waits
for the page to confirm.

`record-approve.js` records the other half — the merchant approving from their
dashboard. It seeds a waiting reference first with `seed-reference.php`.

```bash
node tools/media/record-approve.js ./frames-approve
```

Each run writes JPEG frames plus a `frames.txt` carrying the real duration of
every frame, so the GIF keeps the original timing:

```bash
ffmpeg -y -f concat -safe 0 -i frames/frames.txt \
  -vf "crop=1120:700:0:135,scale=880:-1:flags=lanczos,fps=11,split[a][b];\
[a]palettegen=max_colors=144:stats_mode=diff[p];\
[b][p]paletteuse=dither=bayer:bayer_scale=4:diff_mode=rectangle" \
  -loop 0 docs/screenshots/demo-checkout.gif
```

Keep each GIF under about 500 KB. Drop `fps`, narrow the crop or lower
`max_colors` if it grows past that.

## A warning about references

A UTR can only ever be claimed once per merchant — that is deliberate, and it
will fail a second recording that reuses one. `record-checkout.js` generates a
fresh reference each run for exactly this reason.
