# Docify Deployment (cPanel Shared Hosting)

This guide is for normal shared hosting with PHP 8.2+, MySQL, and no long-running Node process.

## 1) Build Locally

Run these commands on your local machine before upload:

```bash
composer install --no-dev --optimize-autoloader
npm install
npm run build
```

`npm run build` creates static Vite assets inside `public/build`. You do not need `npm run dev` on hosting.

## 2) Upload Project

Upload the Laravel project to your hosting account (for example `/home/username/docify`).

Point your domain document root to:

`/home/username/docify/public`

If your host cannot point directly to `public`, keep app files outside `public_html` and place only the contents of `public` inside `public_html` with corrected paths in `index.php`.

## 3) Environment Setup

Create `.env` from `.env.example` and set production values:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_db
DB_USERNAME=your_user
DB_PASSWORD=your_pass

FILESYSTEM_DISK=public
QUEUE_CONNECTION=sync
PDF_MAX_UPLOAD_SIZE=10485760
PDF_SESSION_EXPIRY_HOURS=24
```

Then run:

```bash
php artisan key:generate
php artisan storage:link
php artisan migrate --force
php artisan optimize
```

## 4) File Permissions

Set write permissions for:

- `storage`
- `bootstrap/cache`

Typical permission setup:

- directories: `755` or `775` (host dependent)
- files: `644`

## 5) Cron Job (Temp File Cleanup)

Add a cron in cPanel:

```bash
0 * * * * /usr/local/bin/php /home/username/docify/artisan schedule:run >> /dev/null 2>&1
```

`schedule:run` executes `pdf:cleanup --force` hourly (configured in `routes/console.php`).

## 6) Verify

Check:

1. `GET /` landing page loads.
2. `GET /editor` opens editor.
3. PDF upload works.
4. Downloaded edited PDF includes overlays.
5. `php artisan route:list` works on server.

## Notes

- Uploads are stored in `storage/app/public/uploads`.
- Temporary files are deleted after expiry (default 24 hours).
- Queue workers are optional; app uses `QUEUE_CONNECTION=sync` by default for shared hosting.
