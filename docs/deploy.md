# Deploying

Production is an Ubuntu droplet with nginx, PHP-FPM, MySQL and Redis. The site lives in `/var/www/mh-hunt-helper` and is owned by `user`; PHP runs as `www-data`. `public/.htaccess` has no effect there, because nginx ignores it.

## Normal deploy

```bash
cd /var/www/mh-hunt-helper
scripts/deploy.sh
```

It pulls, installs packages, rebuilds Laravel's caches and checks `/up`. It stops at the first step that fails and names it.

- **After editing `.env`, run `php artisan config:cache`.** Laravel keeps using the old values until you do.
- `/up` proves that Laravel starts and that nginx reaches it. It doesn't check the databases.

## First Laravel deploy

Do this once. Visitors see no change until step 6, and that step only affects URLs that don't exist today.

### 1. Upgrade PHP to 8.5

Install it for both FPM and the command line, with the `curl`, `gd`, `mbstring`, `mysql`, `xml` and `zip` extensions. Then check:

```bash
php -v                                # 8.5
php -m | grep -E 'curl|gd|mbstring|pdo_mysql|xml|zip'
ls -l /var/run/php/php-fpm.sock       # must lead to the 8.5 socket
composer self-update                  # 2.4.2 is from 2022
```

If `self-update` says it lacks permission, run it with `sudo`. Load a few pages before going on, so that a PHP problem isn't mistaken for a Laravel one.

### 2. Back up what git doesn't have

```bash
mkdir -p ~/backup
cp public/config.php ~/backup/
sudo cp -rL /etc/nginx/sites-enabled ~/backup/nginx-sites
```

### 3. Get the code

```bash
git pull --ff-only
composer install --no-dev --optimize-autoloader
```

On PHP older than 8.5, `composer install` stops here before changing any package.

### 4. Create `.env`

```bash
cp .env.example .env
sudo chgrp www-data .env && chmod 640 .env
```

Fill it in from `public/config.php`. Put passwords and keys in single quotes: without them, everything after a `#` is dropped.

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://www.mhct.win`
- `DB_HUNTS_*` from `$servername` and the lines below it, `DB_MAPS_*` from `$mms_*`, and `DB_CONVERTIBLES_*` from `$convertible_*`
- `UUID_HASH_1` and `UUID_HASH_2` from `$random_uuid_hash_*`

The legacy hunts connection ignores `$port` and always uses the default, so use `DB_HUNTS_PORT=3306` whatever `config.php` says.

### 5. Folder permissions, key and caches

Laravel's cached config contains the passwords, so nobody but `user` and `www-data` may read these folders. New files inherit the group.

```bash
sudo chgrp -R www-data storage bootstrap/cache
sudo chmod -R u=rwX,g=rwX,o= storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2770 {} +

php artisan key:generate
php artisan config:cache
php artisan route:cache
```

Now open `https://www.mhct.win/laravel.php`. It should show Laravel's plain "404 | Not Found" page. If it shows an error or a blank page, fix that before touching nginx; `storage/logs/` has the details.

### 6. Send missing URLs to Laravel

Change two lines in the site's nginx config and leave the rest alone:

```nginx
location / {
    try_files $uri $uri/ /laravel.php?$query_string;    # was: try_files $uri $uri/ =404;
}

location ~ \.php$ {
    try_files $uri /laravel.php?$query_string;          # was: try_files $uri $uri/ =404;
    # ...
}
```

```bash
sudo nginx -t && sudo systemctl reload nginx
```

### 7. Check

- `/up` says "Application up".
- The home page and one search page look as before.
- A hunt sent by the extension is saved.

### 8. Later: switch to the new `config.php`

The old `public/config.php` keeps working, so this can wait. It makes the legacy pages read `.env` too, leaving one place to change a setting.

```bash
cp public/config.php.example public/config.php
```

Then repeat step 7. To go back, copy `~/backup/config.php` over it. If a setting is missing from `.env`, the pages stop with an error that names it.

## Undoing it

**Change nginx first, then the code.** While nginx points to `laravel.php`, removing that file turns every missing URL into a server error.

1. Put the two nginx lines back to `=404`, then `sudo nginx -t && sudo systemctl reload nginx`. Laravel is now unreachable and the site works as it did before.
2. If you switched `config.php`, copy the backup back.
3. Only then, if you need to, revert the code.

## Commands that are blocked

`php artisan migrate`, its variants and `db:wipe` refuse to run, because they could drop the live tables. [`database/baseline/README.md`](../database/baseline/README.md) explains why.
