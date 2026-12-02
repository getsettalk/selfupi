# Deployment

## nginx + PHP-FPM

```nginx
server {
    listen 443 ssl http2;
    server_name pay.example.com;

    root /var/www/selfupi/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/pay.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/pay.example.com/privkey.pem;

    client_max_body_size 4m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT   $realpath_root;
    }

    # Nothing outside public/ is reachable because root points at public/.
    location ~ /\.(?!well-known) { deny all; }
}
```

Set `FORCE_HTTPS=true` in `.env` so cookies are secure and HSTS is sent.

## Apache

Point the vhost's `DocumentRoot` at `…/selfupi/public` and allow `.htaccess`
overrides (`AllowOverride All`). The bundled `public/.htaccess` does the rest.

If you cannot move the document root, upload the whole project into `public_html`:
the root `.htaccess` forwards into `public/` and denies `src/`, `storage/`,
`config/`, `database/`, `tests/`, `bin/`, `examples/`, `.git/` and `.env`.
Then **verify it worked** — see "Check nothing private is served" below.

## Shared hosting (Hostinger, and hosts like it)

Yes, SelfUPI runs on ordinary shared hosting. It is plain PHP with no Composer
step, no build step and no daemon. The only things you need are PHP 8.1+, a
database, and a cron entry.

### The one thing to get right

Hostinger does **not** let you change a site's document root on its Web,
WordPress or Cloud plans — it is always `public_html`
([their own article says so](https://www.hostinger.com/support/1583494-what-is-the-path-to-your-website-s-root-home-directory-and-how-to-change-it-in-hostinger/)).
So the project root ends up web-facing, and the bundled `.htaccess` files are
what keep `.env`, the database and the source out of reach. They work on
Hostinger's LiteSpeed, which reads `.htaccess` — but confirm it rather than
assume it.

### Step by step

1. **Pick the PHP version.** hPanel → *Advanced* → *PHP Configuration*. Choose
   8.1 or newer, and make sure `pdo`, `openssl`, `mbstring` and `json` are on.
   `curl` and `gd` are optional but worth enabling.

2. **Upload the project into `public_html`.** Use *File Manager* or FTP. Either
   the whole repository, or a zip you extract there. Do not upload `.env` yet.

3. **Create the database.** hPanel → *Databases* → *MySQL Databases*. Note the
   database name, user and password — Hostinger prefixes them, e.g. `u123456789_selfupi`.
   SQLite also works, but on shared hosting MySQL is the safer default because
   the database file never sits under `public_html`.

4. **Run the installer in a browser.** Open `https://yourdomain.com/install`.
   It checks the environment, writes `.env`, creates the tables and makes your
   admin account. The page refuses to load again once an account exists.

   No SSH needed. If you do have SSH, `php bin/selfupi install` does the same
   thing from a terminal.

5. **Fix permissions if the installer complains.** In File Manager, set
   `storage` and everything under it to `755` (folders) and the project folder
   writable enough to create `.env`.

6. **Schedule the worker.** hPanel → *Advanced* → *Cron Jobs*, every minute:

   ```
   /usr/bin/php /home/uXXXXXXXXX/domains/yourdomain.com/public_html/bin/selfupi worker --once
   ```

   Replace the path with your real one (File Manager shows it). Without this,
   orders still expire and payments are still verified when the checkout page
   polls — you only lose **webhook retries**.

   Hostinger's cron UI dislikes characters like `>/dev/null 2>&1`; if you want
   to silence output,
   [put the command in a `.sh` file and schedule that](https://support.hostinger.com/en/articles/5487835-how-to-set-up-a-cron-job-with-special-characters-via-hostinger-hpanel).

7. **Turn on HTTPS**, then set `FORCE_HTTPS=true` and `APP_DEBUG=false` in
   `.env`.

### Check nothing private is served

This is the step people skip. After installing, open each of these in a
browser. **Every one must give 403 or 404 — none may download:**

```
https://yourdomain.com/.env
https://yourdomain.com/bin/selfupi
https://yourdomain.com/src/Core/Db.php
https://yourdomain.com/storage/db/selfupi.sqlite      (only if you chose SQLite)
```

With SSH, one command does it:

```bash
php bin/selfupi doctor --probe
```

It asks your own public URL for exactly those paths and tells you which, if
any, came back. The admin overview also shows a warning when it can see that
the project root is the document root.

If anything *does* download: your host is ignoring `.htaccess`. Move the
project out of `public_html` and point the domain at `selfupi/public`, or
switch hosts. Do not take payments until this is clean.

### Keeping SQLite safe on shared hosting

If you prefer SQLite, put the database file **outside** `public_html` so a
misconfigured server cannot serve it at all:

```ini
DB_DRIVER=sqlite
DB_SQLITE_PATH=/home/uXXXXXXXXX/selfupi-data/selfupi.sqlite
```

Create that folder first; it just has to be writable by PHP.

### What needs SSH, and what does not

| Task | Needs SSH? |
| --- | --- |
| Install | No — use `/install` in a browser |
| Upgrades (`git pull` or re-upload) | No — pending migrations run on the next request |
| Worker / webhook retries | No — hPanel cron runs it |
| `doctor`, `demo:seed`, `admin:create` | Yes, or run them over a one-off cron entry |

Hostinger enables SSH on its higher shared tiers rather than all of them, and
it is off until you switch it on in hPanel → *Advanced* → *SSH Access*
([details](https://www.hostinger.com/support/10441250-how-to-connect-to-a-hosting-plan-remotely-using-ssh-in-hostinger/)).
Plan names and inclusions change, so check the current plan page rather than
trusting a tutorial.

### Limits worth knowing

- Shared PHP processes are short-lived. Run the worker as `--once` from cron,
  never as the long-running loop.
- If `curl` and `allow_url_fopen` are both disabled, outbound webhooks cannot
  be sent at all. `doctor` reports this explicitly.
- If the DNS functions are disabled, SelfUPI can only screen webhook hosts by
  name instead of resolving them. `doctor` says so; it is not fatal.
- Some hosts cap cron to every 5 or 15 minutes. That only delays webhook
  retries.

## The worker

```ini
# /etc/systemd/system/selfupi-worker.service
[Unit]
Description=SelfUPI worker
After=network.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/selfupi
ExecStart=/usr/bin/php bin/selfupi worker
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

Or, on hosting with only cron:

```
* * * * * cd /var/www/selfupi && php bin/selfupi worker --once >/dev/null 2>&1
```

## MySQL instead of SQLite

```sql
CREATE DATABASE selfupi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'selfupi'@'localhost' IDENTIFIED BY 'a strong password';
GRANT ALL PRIVILEGES ON selfupi.* TO 'selfupi'@'localhost';
```

```ini
DB_DRIVER=mysql
DB_HOST=127.0.0.1
DB_DATABASE=selfupi
DB_USERNAME=selfupi
DB_PASSWORD=…
```

Then `php bin/selfupi migrate`. The same migrations run on both engines.

SQLite is genuinely fine for one merchant and modest volume; it is the default for
a reason. Move to MySQL when you have several merchants or concurrent workers.

## Behind a proxy or CDN

Set `TRUSTED_PROXIES` to the proxy's IPs. Only then is `X-Forwarded-For` trusted
for rate limiting and audit logs — otherwise anyone could spoof their IP.

## Backups

Back up three things:

1. `.env` — specifically `APP_KEY`. **Without it, stored webhook secrets and Paytm
   keys cannot be decrypted.**
2. the database (`storage/db/selfupi.sqlite`, or your MySQL dump)
3. `storage/uploads/` (merchant logos)

```bash
sqlite3 storage/db/selfupi.sqlite ".backup '/backups/selfupi-$(date +%F).sqlite'"
```

## Upgrading

```bash
git pull
php bin/selfupi migrate
```

Pending migrations also run automatically on the first web request after a deploy,
so a `git pull` alone will not leave the schema behind.

## Health checks

`GET /health` returns 200 with a JSON body while the database is reachable and
`storage/` is writable, and 503 otherwise. Point your uptime monitor at it.
