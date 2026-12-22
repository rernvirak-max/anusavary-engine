# Anusavary engine

Laravel API for Anusavary, a private self-hosted family photo archive. The Quasar front end lives in [rernvirak-max/anusavary](https://github.com/rernvirak-max/anusavary).

This repository is the Laravel API for Anusavary. S1 added Sanctum sessions, roles, Gates, Policies, and private disks. S2 adds upload, untouched originals, variants, and per-owner duplicate detection. S3 adds EXIF dates, approximate dates, captions, and stories. S6 adds visibility, sharing, shared albums, invites, trash, and moderation. S5 adds timeline search, filters, and original downloads.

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

Layout:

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

On Coolify, run three apps from the same image `ghcr.io/rernvirak-max/anusavary-engine:latest`:

- API: default command (`apache2-foreground`)
- Queue worker command: `php artisan queue:work --sleep=1 --tries=3 --max-time=3600`
- Scheduler command: `php artisan schedule:work`

The image entrypoint caches config and routes, then runs the command you pass. Set the same environment variables on all three. Point `storage/app/private` at a persistent volume.

## Coolify

GitHub Actions builds the Dockerfile on push to `main` and publishes `ghcr.io/rernvirak-max/anusavary-engine:latest` (and the short commit SHA). Coolify apps should pull that image. The Dockerfile is Apache + PHP 8.3 + Imagick + libheif, with `curl` installed so the `/up` health check can run.

Suggested Coolify settings:

- Build pack: Docker Image
- Docker Image: `ghcr.io/rernvirak-max/anusavary-engine:latest`
- Port: 80
- Persistent volume: `/var/www/html/storage/app/private`
- Health check: `/up`
- Release command: `php artisan migrate --force`

After the first deploy of this fix, rebuild missing derivatives:

```bash
php artisan photos:regenerate-derivatives
```

If the GHCR package is private, add a Coolify registry credential for `ghcr.io`.

Required environment variables include `APP_KEY`, `APP_URL` (https in production), `DB_*`, `FRONTEND_URLS`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`, `SESSION_LIFETIME=129600`, `SESSION_EXPIRE_ON_CLOSE=false`, `OWNER_*` for the first seed, and the storage driver settings. Leave `ORIGINALS_ROOT` and `VARIANTS_ROOT` blank unless the disks live outside `storage/app/private`.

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

Feature tests cover login, logout, me, disabled registration, role gates, upload, originals, variants, duplicates, dates, captions, sharing, invites, trash, and the permission matrix.

## Upload and photos

`POST /api/uploads` accepts `file` or `files[]`. Optional `batch_id` applies defaults from `POST /api/upload-batches`. Each file returns:

```json
{
  "results": [
    {
      "status": "created",
      "photo_id": "uuid",
      "message": "Photo stored.",
      "processing_status": "ready",
      "original_name": "scan.jpg",
      "trashed": false,
      "restore": false
    }
  ],
  "batch_id": null
}
```

`status` is `created`, `duplicate`, or `rejected`. A duplicate includes the existing `photo_id`. If that photo is in trash, `trashed` and `restore` are true.

Allowed types are JPEG, PNG, HEIC, TIFF, and WebP, up to 50 MB (`UPLOAD_MAX_KILOBYTES`). The real file content is checked, not the extension. `GET /api/uploads/limits` returns the same limits for the front end.

Uploads are Private and owned by the signed-in Admin or Member. A Viewer gets 403.

Originals are stored at `originals/{sha256[0..1]}/{sha256}.{ext}` on the private originals disk. The stored SHA-256 must match the upload. The same bytes are stored once on disk and reused by later records.

`ProcessPhoto` writes `variants/{uuid}/thumb.webp` (~400 px) and `variants/{uuid}/web.webp` (~2048 px), corrects orientation, strips metadata by encoding WebP, and never upscales. HEIC originals stay HEIC; variants are converted with Imagick or `heif-convert`. If conversion fails, the original stays, `processing_status` is `failed`, and thumb/web return a placeholder. The owner or Admin can `POST /api/photos/{uuid}/processing/retry`.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/photos?scope=&q=&from_year=&to_year=&album=&undated=&page=` | Visible photos, search and filters, timeline sort |
| GET | `/api/timeline/summary?scope=` | Year counts and undated count |
| POST | `/api/downloads` | Queue a ZIP of visible originals |
| GET | `/api/downloads/{id}` | ZIP status and signed download URL |
| GET | `/api/photos/{uuid}` | Detail, including date fields, caption, story, and `processing_status` |
| PATCH | `/api/photos/{uuid}` | Caption, story, and date; the original file is never rewritten |
| POST | `/api/photos/bulk` | Apply one date and optional caption to many photo ids |
| GET | `/api/photos/{uuid}/thumb` | Authenticated thumbnail |
| GET | `/api/photos/{uuid}/web` | Authenticated web variant |
| GET | `/api/photos/{uuid}/original` | Authenticated original download |

Signed-out file requests return 401. A photo the user cannot see returns 404.

## Dates and captions

During `ProcessPhoto`, EXIF `DateTimeOriginal` sets a Day date with source `exif`. Missing or invalid EXIF (future, or before 1850) leaves the date Unknown. File modification time is never used.

Manual dates accept `date_precision` of `day`, `month`, `year`, `decade`, `circa`, or `unknown`. Year plus `date_approximate: true` stores `around 1998` as 1997–1999. A decade stores `1990s` as 1990–1999. A manual edit always sets source `manual`.

Photo payloads include `date_label` plus `taken_start`, `taken_end`, `date_precision`, `date_approximate`, and `date_source`. Captions and stories are stored as UTF-8, including Khmer.

`POST /api/photos/bulk` takes `photo_ids` and the same date/caption fields. Each id returns `updated`, `forbidden`, or `not_found`. A Member can edit only their own photos. The Admin can edit any photo.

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
