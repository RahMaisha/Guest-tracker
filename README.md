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

## Deploy on Render

1. In Render, choose **New > Blueprint** and connect this repository.
2. Enter an `ADMIN_PASSWORD` when asked.
3. Sign in as `admin@example.com` with that password.

The free plan is a demo only: the database is erased whenever the service restarts or sleeps.

Staff and company names in this repository are made-up sample data.
