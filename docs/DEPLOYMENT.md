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
`config/`, `database/`, `tests/` and `.env`.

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
