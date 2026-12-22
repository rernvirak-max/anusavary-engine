# Anusavary engine

Laravel API for Anusavary, a private self-hosted family photo archive. The Quasar front end lives in [rernvirak-max/anusavary](https://github.com/rernvirak-max/anusavary).

This repository is the S1 Foundation back end: Sanctum SPA sessions, Admin / Member / Viewer roles, Gates and base Policies, visibility-scope foundations, private storage disks, and a queue worker.

## Why MySQL

The API uses **MySQL** (utf8mb4). Laravel Herd Pro and Coolify both provide MySQL with little setup, and utf8mb4 stores Khmer captions correctly. Tests run on SQLite in memory.

## Requirements

- PHP 8.3+
- Composer
- MySQL 8
- Laravel Herd (local API)

## Local setup with Herd

1. Clone this repo into a Herd parked directory, for example `~/Herd/anusavary-engine`.
2. Copy the environment file and set values:

```bash
cp .env.example .env
```

3. Create a MySQL database named `anusavary` (Herd Pro, DBngin, or another local MySQL).
4. Set `APP_URL` to the Herd URL, typically `http://anusavary-engine.test`.
5. Set owner credentials. The seeder reads these and never uses hard-coded passwords:

```
OWNER_NAME=Your Name
OWNER_EMAIL=you@example.com
OWNER_PASSWORD=choose-a-long-password
```

6. Install, migrate, and seed:

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed
```

7. Open `http://anusavary-engine.test/up` to confirm the API is running.

Herd serves the API. The Quasar app is a separate origin, so Sanctum cookie auth needs:

- `GET /sanctum/csrf-cookie` before login
- `POST /api/login` with `email` and `password`
- Axios (or equivalent) with `withCredentials: true` and `withXSRFToken: true`
- `FRONTEND_URLS` listing the Quasar origin, for example `http://localhost:9000`
- `SANCTUM_STATEFUL_DOMAINS` listing that host and port

If the SPA and API do not share a parent domain, proxy Quasar to the Herd API during local development, or serve both on `localhost` ports. Cross-site cookies between `localhost:9000` and `anusavary-engine.test` will not stick.

Public registration is off. Accounts after the owner will be created by invite in a later slice.

## Auth endpoints

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/sanctum/csrf-cookie` | CSRF cookie for the SPA |
| POST | `/api/login` | Start a session |
| POST | `/api/logout` | End the session |
| GET | `/api/me` | Current user, role, and capability flags |

Signed-out requests to photo, thumbnail, and original URLs return 401. Files are never served from a public disk.

## Roles

`users.role` is `admin`, `member`, or `viewer`.

- Gates cover role-level actions: manage users, invites, settings, moderation, upload, edit, delete, share, download.
- `PhotoPolicy` and `AlbumPolicy` cover per-record view, update, delete, share, download, and album contribute.
- `Photo::visibleTo($user)` and `Album::visibleTo($user)` are the query scopes later lists and search should use. Admins bypass them through the `view-all-content` gate.

A Viewer calling upload, edit, or delete gets 403. A Member or Viewer calling user, invite, or settings endpoints gets 403.

## Storage

Originals, variants, exports, and backups use private disks. Nothing in those disks is linked under `public/`.

Default: local volume under `storage/app/private/`.

MinIO or another S3-compatible store:

```
ORIGINALS_DRIVER=s3
ORIGINALS_BUCKET=anusavary
ORIGINALS_ENDPOINT=http://minio:9000
ORIGINALS_USE_PATH_STYLE_ENDPOINT=true
ORIGINALS_ACCESS_KEY_ID=...
ORIGINALS_SECRET_ACCESS_KEY=...
```

Layout reserved for later slices:

```
originals/{sha256[0..1]}/{sha256}.{ext}
variants/{uuid}/thumb.webp
variants/{uuid}/web.webp
exports/{uuid}.zip
backup/db/{yyyy-mm-dd}.sql.gz
```

## Queue worker and scheduler

Default queue driver is `database`, so a home Coolify install does not need Redis.

```bash
php artisan queue:work --sleep=1 --tries=3
php artisan schedule:work
```

On Coolify, run the web container from the Dockerfile, then add two more resources from the same image:

- Queue worker command: `php artisan queue:work --sleep=1 --tries=3 --max-time=3600`
- Scheduler command: `php artisan schedule:work`

Set the same environment variables on all three. Point `storage/app/private` at a persistent volume.

## Coolify

Build with the included `Dockerfile` (Apache + PHP 8.3 + Imagick + libheif) or Nixpacks. Nixpacks is enough for S1; the Dockerfile is the better choice once HEIC variants land in S2.

Suggested Coolify settings:

- Build pack: Dockerfile
- Port: 80
- Persistent volume: `/var/www/html/storage/app/private`
- Health check: `/up`
- Release command: `php artisan migrate --force`

Required environment variables include `APP_KEY`, `APP_URL`, `DB_*`, `FRONTEND_URLS`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`, `OWNER_*` for the first seed, and the storage driver settings.

For HTTPS on a shared parent domain:

```
SESSION_DOMAIN=.example.com
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=photos.example.com
FRONTEND_URLS=https://photos.example.com
```

Trust proxies is enabled so Coolify TLS termination still produces secure cookies.

## HEIC

Checked during S1:

- PHP GD cannot decode HEIC.
- Imagick can decode HEIC only when ImageMagick is built with libheif and the libde265 plugin.
- Laravel 13.24+ accepts HEIC uploads in the `image` rule, but conversion still needs that Imagick stack.
- iPhone photos from recent iOS versions need a current libheif (about 1.18+). Distro packages can lag.
- Fallback: keep the HEIC original and convert variants with `heif-convert` if Imagick cannot read the file. If conversion fails, keep the original and show a placeholder.

On the server:

```bash
php artisan anusavary:heic-support
```

## Tests

```bash
php artisan test
```

Feature tests cover login, logout, me, disabled registration, and role gates.

## Environment variables

See `.env.example`. The important ones:

| Variable | Purpose |
| --- | --- |
| `APP_URL` | API URL |
| `FRONTEND_URLS` | Quasar origins for CORS |
| `SANCTUM_STATEFUL_DOMAINS` | SPA hosts that receive session cookies |
| `SESSION_DOMAIN` | Parent cookie domain in production |
| `DB_*` | MySQL connection |
| `OWNER_NAME`, `OWNER_EMAIL`, `OWNER_PASSWORD` | First Admin account |
| `ORIGINALS_DRIVER` | `local` or `s3` |
| `QUEUE_CONNECTION` | `database` by default |
| `VIEWERS_CAN_DOWNLOAD` | Spec assumes `true` |
