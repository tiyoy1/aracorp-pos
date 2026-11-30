# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

AracorpPOS: point-of-sale system. Laravel 13 + Filament 5 (admin/cashier UI, business logic) plus a separate Python Flask + Pandas service (`analytics/analytics.py`) that reads the **same MySQL database** directly and serves analytics over REST.

## Commands

- Setup: `composer setup` (install, .env, key, migrate, npm build)
- Dev (server + queue + vite): `composer dev`
- Analytics service: `cd analytics && pip install -r requirements.txt && python analytics.py`
- Tests (clears config, runs Pint check, then tests): `composer test`
- Single test: `php artisan test --filter=StockMovementObserverTest` (or `tests/Feature/StockMovementObserverTest.php`)
- Lint/format: `composer lint` (Pint); check only: `composer lint:check`
- First owner + roles + store name: `php artisan pos:install` (demo data only: `php artisan db:seed --class=DemoSeeder`)
- Production: `docker compose up -d --build` (app = Apache image from `dockerfile`, `analytics/Dockerfile` = gunicorn, MySQL). `docker/entrypoint.sh` caches config at boot and migrates when `RUN_MIGRATIONS=true`.

## Architecture

**Inventory is driven by model observers, not controllers.** All registered in `app/Providers/AppServiceProvider.php`. The chain:

- `TransactionItemObserver`: on `creating`, checks stock and snapshots `price`/`cost_price` from the product and computes `subtotal`; on `created`, creates an `out` `StockMovement` and recalculates `Transaction.total_price`. Updates adjust only the original `out` movement.
- `StockMovementObserver`: the **single place that mutates `products.stock`** (increment for `in`, decrement for `out`, reverses on update/delete). Anything that changes stock should create/modify a `StockMovement`, never touch `stock` directly.
- `PurchaseOrder(Item)Observer`: receiving stock → `in` movements.
- `ReturnItemObserver`: validates against `TransactionItem::returnableQuantity()`, refunds at the original sale price, creates an `in` movement, and recalculates `ReturnTransaction.total_refund`.

Observers throw exceptions on invalid stock/returns; callers (Filament forms, `Cashier` page) rely on that.

**UI** is Filament (`app/Filament/Resources/*`, panel config in `app/Providers/Filament/AdminPanelProvider.php`). Custom pages: `Cashier.php` (cart/checkout), `Dashboard.php` and `Analytics.php` (fetch from the Python service via `Http` with header `X-API-Key: config('services.analytics.key')`). Roles via spatie/laravel-permission: `owner`, `manager`, `cashier` (cashier-only users get restricted dashboard).

**Analytics service** (`analytics/analytics.py`): Flask routes under `/analytics/*`, each guarded by `require_api_key` (compares `X-API-Key` to `ANALYTICS_API_KEY` env). Reads the same `.env` / `DB_*` names as Laravel; refuses to start without `ANALYTICS_API_KEY`. Laravel reaches it via `config('services.analytics.url')` (`ANALYTICS_URL`). It queries Laravel's tables by raw SQL, so schema changes in migrations must be mirrored there.

