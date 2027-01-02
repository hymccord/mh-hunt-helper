# Contributing

**Number 1 Rule: Keep the PRs small. They should have one and only one purpose. The smaller the better.**

## Environment Setup

If you'd like a relatively simple way to set up your own development environment for contributing to this project, here are some instructions using Docker containers.

### Method 1: Docker Compose (Recommended)

1. Clone this repo or fork it and clone your fork. Install [Docker Desktop](https://www.docker.com/products/docker-desktop/) (includes Docker Compose v2)
2. In the new directory, make your local copies of the example files:

```bash
cp -n docker-compose.yml.example docker-compose.yml
cp -n .env.example .env
for f in public/*.example; do cp -n "$f" "${f%.example}"; done
```

   `-n` leaves files you already have alone.

   The defaults in `.env` match the Docker database, so you don't need to edit anything. Both Laravel and the legacy pages read their settings from `.env`.

3. Build and start the containers, then install the PHP packages. The first run takes a while, because it downloads the database and images.

```bash
docker compose up -d --build
docker compose exec mhct composer install
docker compose exec mhct php artisan key:generate
```

   1. :warning: These database images are likely far out of date. It's recommended to build these yourself from the [m-h-c-t/mhct-db-docker](https://github.com/m-h-c-t/mhct-db-docker)
4. Open http://localhost:8080 for the site, and http://localhost:8080/up to check that Laravel runs. The database is on port 3306. Changes to the code show up immediately.

**Already set up from before Laravel was added?** Run the same steps. Your `config.php` keeps working as it is. To have it read `.env` too, move your settings into `.env` and copy `public/config.php.example` over it.

To add other databases, uncomment them in `docker-compose.yml`, fill in their `DB_MAPS_*` or `DB_CONVERTIBLES_*` settings in `.env`, and run `docker compose up -d` again

### Method 2: Podman (Docker Alternative)

Podman supports Docker Compose files natively:

```bash
podman compose up -d
```

Follow the same configuration steps as Method 1.

## Debugging

You can debug PHP files using Visual Studio Code with Xdebug. Follow these steps:

### 1. Install PHP Debug Extension

Install the recommended extensions for this repo when prompted by VSCode.

### 2. Install Browser Extension

Install a browser extension to easily trigger Xdebug sessions:

- [Chrome Xdebug Extension](https://chromewebstore.google.com/detail/xdebug-chrome-extension/oiofkammbajfehgpleginfomeppgnglk?hl=en)
- [Firefox Xdebug Helper](https://addons.mozilla.org/en-US/firefox/addon/xdebug-helper-for-firefox/)

Set the IDE key to **PhpStorm** in the extension settings. The XDEBUG trigger header is configured to PHPSTORM in this repo's dockerfile.

### 3. Start Debugging

1. Ensure your Docker containers are running (`docker compose up -d`)
2. Set breakpoints in your PHP files by clicking in the gutter next to line numbers
3. In VS Code, go to the Run and Debug view (Ctrl+Shift+D) and select "Listen for Xdebug"
4. Click the green play button to start listening for Xdebug connections
5. In your browser, enable the Xdebug extension (click the icon and select "Debug")
6. Navigate to your local site (http://localhost:8080)
7. VS Code should stop at your breakpoints, allowing you to inspect variables, step through code, and use the debug console

### Troubleshooting

- If breakpoints aren't being hit, verify the `pathMappings` in launch.json match your Docker volume configuration
- Check that port 9003 isn't blocked by your firewall
- Ensure the Xdebug browser extension is enabled and set to "Debug" mode
