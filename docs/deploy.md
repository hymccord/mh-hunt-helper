# Deploying

Production is an Ubuntu droplet with nginx, PHP-FPM, MySQL and Redis. The site lives in `/var/www/mh-hunt-helper` and is owned by `user`; PHP runs as `www-data`. `public/.htaccess` has no effect there, because nginx ignores it.

## Normal deploy

```bash
cd /var/www/mh-hunt-helper
scripts/deploy.sh
```

It checks that `.env` can be read, pulls, installs packages, rebuilds Laravel's caches and checks `/up`. It stops at the first step that fails and names it.

- **After editing `.env`, run both of these:**

  ```bash
  sudo -u www-data test -r .env && echo ok    # the website can still read it
  php artisan config:cache                    # Laravel keeps using the old values until you do
  ```

  Some editors and `sed -i` replace the file, which can change its group. If the first command doesn't print `ok`, run `sudo chgrp www-data .env && chmod 640 .env`. Once `config.php` reads `.env` (step 8), most pages fail while the website can't read it, and `/up` won't show it.
- `/up` proves that Laravel starts and that nginx reaches it. It doesn't check the databases.

## First Laravel deploy

Do this once, in order. If a check fails, stop and fix it before going on. If PHP is right (step 1), visitors see no change until step 6, and that step only affects URLs that don't exist today.

### 1. Check PHP 8.5

The server was upgraded to 8.5 on 2027-01-02. Check both FPM and the command line, because they can be on different versions. Both need the `curl`, `gd`, `mbstring`, `mysql`, `xml` and `zip` extensions, and any settings you had changed in `/etc/php/8.2/fpm`.

```bash
php -v                                       # command line: 8.5
readlink -f /var/run/php/php-fpm.sock        # the website: must end in php8.5-fpm.sock
php -m | grep -E 'curl|gd|mbstring|pdo_mysql|xml|zip'
php-fpm8.5 -m | grep -E 'curl|gd|mbstring|pdo_mysql|xml|zip'
composer self-update                         # 2.4.2 is from 2022
```

**Don't start step 3 until the socket ends in `php8.5-fpm.sock`.** If the website still runs on 8.2, step 3 succeeds but hunts stop being saved, because the new packages refuse to load on older PHP.

If `self-update` says it lacks permission, run it with `sudo`. Load a few pages and check that a hunt is saved before going on, so that a PHP problem isn't mistaken for a Laravel one.

### 2. Back up what git doesn't have

The backup holds every password, so only you should be able to read it. Keep the old packages too, in case the new ones cause trouble.

```bash
mkdir -p ~/backup && chmod 700 ~/backup
cp public/config.php ~/backup/
cp -r vendor ~/backup/vendor
sudo cp -rL /etc/nginx/sites-enabled ~/backup/nginx-sites
```

### 3. Get the code

```bash
git pull --ff-only
composer install --no-dev --optimize-autoloader
```

If the command line is older than 8.5, `composer install` stops here before changing any package.

Now check that a hunt sent by the extension is still saved. If not, `rm -r vendor && cp -r ~/backup/vendor vendor` brings the old packages back.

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
- `GIVEAWAY_*` from `$giveaway_*`. An end time left at 0 turns giveaways off.
- `HTAPI`, `QUERY_USER_AGENT` and `MARKETHUNT_DOMAIN` from the variables of the same name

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

First check that `.env` holds the same settings. This prints the names of any that differ, never the values:

```bash
php scripts/compare-config.php
```

Fix `.env` until it says they match, or until you're happy with each difference, because **a setting left blank in `.env` is used as blank, without an error.** If you changed `.env`, run `php artisan config:cache`.

Then switch, but only if the website can read `.env`. If this prints nothing, nothing was switched: run `sudo chgrp www-data .env && chmod 640 .env` and try again.

```bash
sudo -u www-data test -r .env && cp public/config.php.example public/config.php && echo switched
```

Repeat step 7, and also check a map page (`/mapper.php`) and a converter page (`/converter.php`). To go back, copy `~/backup/config.php` over it.

## Undoing it

**Change nginx first, then the code.** While nginx points to `laravel.php`, removing that file turns every missing URL into a server error.

1. Put the two nginx lines back to `=404`, then `sudo nginx -t && sudo systemctl reload nginx`. Laravel is now unreachable and the site works as it did before.
2. If you switched `config.php`, copy the backup back.
3. Only then, if you need to, revert the code.

## Commands that are blocked

`php artisan migrate`, its variants, `schema:dump` and `db:wipe` refuse to run, to protect the live tables. [`database/baseline/README.md`](../database/baseline/README.md) explains why.
