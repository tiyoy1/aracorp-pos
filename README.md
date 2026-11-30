# AracorpPOS 🏪

A modern Point of Sale system built with Laravel + Python.

## Screenshots

### Cashier Screen
<img width="1832" height="865" alt="image" src="https://github.com/user-attachments/assets/d73fd5d8-27b7-4aba-bdbb-72fde7cdaa32" />

### Analytics Dashboard
<img width="1857" height="873" alt="image" src="https://github.com/user-attachments/assets/67f15bc2-a344-480e-85c9-9cbfc3bfbf82" />

## Tech Stack
- Laravel 13 + Filament
- Python Flask + Pandas
- MySQL

## Features
- Product & inventory management
- Real-time cashier screen with cart
- Automatic stock tracking via observers
- Python-powered sales analytics
- Low stock alerts

## Architecture
Laravel handles business logic and UI.
Python reads the same MySQL database
and serves analytics via REST API.

## Setup
1. Clone the repo
2. `composer install`
3. `cp .env.example .env`
4. `php artisan migrate`, then `php artisan pos:install` (creates the roles, the first owner and the store name; add `php artisan db:seed --class=DemoSeeder` only for demo data)
5. `cd analytics && pip install -r requirements.txt`
6. Run Laravel: `php artisan serve`
7. Run Python: `python analytics.py`

   Both read the same `.env`; set `ANALYTICS_API_KEY` first or the analytics service refuses to start.

## Production (Docker)
1. `cp .env.example .env` and fill in `APP_KEY` (`php artisan key:generate --show`), `APP_URL`,
   `DB_USERNAME` (not `root`), `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `ANALYTICS_API_KEY`
2. `docker compose up -d --build` → app on port 8000; migrations run on boot
3. Create the first owner once: `docker compose exec app php artisan pos:install` (use `db:seed --class=DemoSeeder` only for demo data)
4. The `queue` service (`queue:work`) processes product imports and data exports; keep it running
5. Put a TLS-terminating reverse proxy (Caddy, nginx, Cloudflare) in front of port 8000

Backups (run daily from cron on the host, keep copies off the server):

```sh
docker compose exec -T mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE"' | gzip > backup-$(date +%F).sql.gz
```
