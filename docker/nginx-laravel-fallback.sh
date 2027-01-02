#!/bin/sh
# Point the base image's nginx fallbacks at Laravel's entry file, public/laravel.php. Run at image build, as root.
# Stops the build if the base config isn't what we expect, so an image update can't silently drop the fallback.
set -eu
cd /etc/nginx

expect() { # expect <count> <file> <exact text>
    found=$(grep -cF -- "$3" "$2" || true)
    if [ "$found" != "$1" ]; then
        echo "$2: expected $1 line(s) containing '$3', found ${found:-none}. Update $0." >&2
        exit 1
    fi
}

sites='site-opts.d/http.conf.template site-opts.d/https.conf.template'
assets='server-opts.d/performance.conf'

for f in $sites; do
    expect 1 "$f" 'try_files $uri $uri/ /index.php?$query_string;'
    expect 1 "$f" 'try_files $uri =404;'
done
expect 3 "$assets" 'try_files $uri /index.php?$query_string;'

sed -i \
    -e '/try_files/s#/index\.php?\$query_string;#/laravel.php?$query_string;#' \
    -e 's#try_files \$uri =404;#try_files $uri /laravel.php?$query_string;#' \
    $sites $assets
