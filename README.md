# Guest Tracker

A front-desk visitor and guest record system built with Laravel: guest intake and history,
host approvals, ID cards, interviews, follow-ups and Excel export.

## Run locally

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Local sign-in after seeding: `admin@example.com` / `admin1234` (set `ADMIN_PASSWORD` to override).

## Deploy on Vercel

1. Import this repository in Vercel. It builds `Dockerfile.vercel` (Container Runtime, beta).
2. Under **Settings > Environment Variables**, add `ADMIN_PASSWORD`, then redeploy.
3. Sign in as `admin@example.com` with that password.

This is a demo only: the database is a file inside the container and is erased whenever
the instance stops, including after a few idle minutes.

Staff and company names in this repository are made-up sample data.
