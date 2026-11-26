# AuroraArchive

AuroraArchive is a private YouTube archiver and local streaming library built on Laravel 13. One production container contains nginx, PHP-FPM, the database queue worker, scheduler, yt-dlp, Deno, FFmpeg, and Supervisor. It uses persistent SQLite by default or an optional external MySQL/MariaDB server.

## Simple Docker deployment

The built-in SQLite deployment only needs three environment variables:

```env
PUID=1000
PGID=1000
TZ=Europe/London
```

Run it with:

```sh
docker run \
  -d \
  --name auroraarchive \
  -e PUID=1000 \
  -e PGID=1000 \
  -e TZ=Europe/London \
  -v /some/directory/auroraarchive-config:/config \
  -v /some/directory/auroraarchive-media:/media \
  -p 8080:80 \
  --stop-timeout 7200 \
  ghcr.io/mxr156/auroraarchive:latest
```

AuroraArchive generates its Laravel encryption key on first startup and stores it in `/config/app.key`. The key is reused automatically after container updates or recreation. Supplying `APP_KEY` manually remains supported but is not required.

The `/config` volume contains the encryption key, SQLite database, and persistent configuration. `/media` contains downloaded media and may point to local or NAS storage. Keep `/config` on local storage when using SQLite.

The published host port may be changed freely, for example `-p 8097:80`. AuroraArchive preserves that port in login redirects, asset URLs, and media URLs without requiring `APP_URL` to match it. Reverse proxies and Cloudflare Tunnel should preserve the original `Host` header and send `X-Forwarded-Proto` as `https`; forwarded host values supplied by clients are discarded at the container boundary.

Malformed Host headers are rejected automatically. Publicly exposed installations can additionally set `AURORAARCHIVE_TRUSTED_HOSTS` to a comma-separated allow-list such as `archive.example.com,192.168.1.20`. Host ports are deliberately omitted from this list, so the same hostname or IP continues to work on any published Docker port.

## Portainer

- Image: `ghcr.io/mxr156/auroraarchive:latest`
- Port: host `8080` to container `80`
- Volumes: `/host/config` to `/config`; `/host/media` to `/media`
- Environment: `PUID`, `PGID`, and `TZ`
- Restart policy: `unless-stopped`
- Stop timeout: `7200` seconds

## External MySQL/MariaDB

Add these variables when using an external database:

```env
DB_CONNECTION=mysql
DB_HOST=192.168.1.20
DB_PORT=3306
DB_DATABASE=auroraarchive
DB_USERNAME=auroraarchive
DB_PASSWORD=your-password
```

The normal `PUID`, `PGID`, and `TZ` variables are still used. Startup validates the selected database, retries access, runs safe pending migrations, and then starts all supervised processes.

### Moving an existing SQLite archive to MySQL/MariaDB

Keep the existing SQLite database and `/config/app.key` backed up. Configure AuroraArchive to use a new, empty MySQL/MariaDB database and allow container startup to run the Laravel migrations. Stop the workers before transferring records:

```sh
docker exec AuroraArchive supervisorctl stop queue scheduler
```

Preview the transfer using the path of the retained SQLite database:

```sh
docker exec AuroraArchive php artisan archive:migrate-database /config/auroraarchive.sqlite
```

After reviewing the table and row counts, perform the transfer:

```sh
docker exec AuroraArchive php artisan archive:migrate-database /config/auroraarchive.sqlite --write
```

The command refuses to use a destination containing archive records, preserves primary IDs, verifies every copied table by row count, and never changes the SQLite source or files under `/media`. It intentionally excludes transient sessions, cache entries, and queued jobs. Keep the same `/config/app.key`, because stored credentials are encrypted with it.

After checking the application, restart its workers:

```sh
docker exec AuroraArchive supervisorctl start queue scheduler
```

## Pulling the private image

The GitHub Actions workflow publishes the image using the repository's built-in `GITHUB_TOKEN`. For a private package, configure Portainer with a **Custom registry**:

- Registry URL: `ghcr.io`
- Username: `MXR156`
- Password: a classic GitHub PAT with `read:packages`

Then select that registry and deploy `mxr156/auroraarchive:latest`. Registry credentials belong in Portainer, not the AuroraArchive environment.

## Development and testing

```sh
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer run dev
php artisan test --compact
vendor/bin/pint --format agent
npm run build
```

## TubeSync analysis

Configure `TUBESYNC_DB_*` with a SELECT-only database account, then run:

```sh
php artisan tubesync:import --dry-run
```

The command only inspects the TubeSync schema. A full mapping requires `SHOW CREATE TABLE` output for its source and media tables plus the old library-root to `/media` path mapping.
