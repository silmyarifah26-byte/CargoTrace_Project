# CargoTrace — Global Shipment Visibility & Tracking Platform

![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=flat-square&logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-Production-336791?style=flat-square&logo=postgresql)
![REST API](https://img.shields.io/badge/REST%20API-Bearer%20Token-0284C7?style=flat-square)
![Maps](https://img.shields.io/badge/Maps-Leaflet.js%20%2B%20OSM-199900?style=flat-square)

**CargoTrace** is a web-based maritime logistics and shipment visibility platform built with **Laravel 13** and **PHP 8.4+** for tracking consignments, enforcing status lifecycles, evaluating deterministic SLA delay thresholds, visualizing port and checkpoint routes on an interactive map, retrieving live port weather forecasts, managing operational exceptions and notifications, switching web UI languages between **Indonesian (`id`, default)** and **English (`en`)**, and exposing stateless JSON REST API endpoints.

- **Live Production URL**: https://cargotraceproject-production.up.railway.app
- **Healthcheck Endpoint**: `GET /up`
- **Architecture & ERD Docs**: [docs/ARCHITECTURE_AND_ERD.md](docs/ARCHITECTURE_AND_ERD.md)
- **Postman Collection**: [docs/CargoTrace.postman_collection.json](docs/CargoTrace.postman_collection.json)

---

## Table of Contents

1. [Project Overview & Problem Statement](#project-overview--problem-statement)
2. [Key Features & Business Rules](#key-features--business-rules)
3. [System Architecture & Database ERD](#system-architecture--database-erd)
4. [Tech Stack](#tech-stack)
5. [Demo Accounts](#demo-accounts)
6. [Local Installation & Setup Guide](#local-installation--setup-guide)
7. [REST API Documentation](#rest-api-documentation)
8. [Hosting & Production Deployment (Railway)](#hosting--production-deployment-railway)
9. [Automated Testing](#automated-testing)
10. [Known Limitations & Future Work](#known-limitations--future-work)
11. [Third-Party Attribution](#third-party-attribution)
12. [Author & Course Info](#author--course-info)

---

## Project Overview & Problem Statement

Maritime freight operations frequently suffer from fragmented status updates, manual delay estimation, and late visibility into customs or weather disruptions between origin and destination seaports. **CargoTrace** centralizes shipment creation, append-only tracking milestones, deterministic SLA breach detection, exception lifecycle management, interactive geospatial route visualization, bilingual web localization (`id` / `en`), and Bearer-token REST APIs within a clean layered Laravel application.

---

## Key Features & Business Rules

### 1. Role-Based Access Control (RBAC)
Enforced server-side via `EnsureUserRole` (`role` middleware), `ApiBearerAuth` (`api.auth` middleware), ownership scoping, and controller checks:
- **Administrator (`admin`)**: Full system access across carriers & ports master data (`/master`), audit logs (`/audit-logs`), shipment creation (`/shipments/create`), tracking events, exception resolution (`/exceptions`), and `DELETE /api/shipments/{shipment}`.
- **Logistics Operator (`operator`)**: Creates shipments (`GET /shipments/create`, `POST /shipments`, `POST /api/shipments`), records chronological tracking milestones, evaluates SLA delays, and reports/resolves operational exceptions.
- **Customer (`customer`)**: Scoped strictly to shipments and notifications belonging to their own account (`customer_id`), with interactive tracking lookup (`?resi=...`), route map visualization, and port weather feed. Cross-customer access returns HTTP `403`.

### 2. Web Shipment Creation & Bilingual Localization (`ID | EN`)
- Operators and Admins can create shipments via the web form (`GET /shipments/create`, `POST /shipments`) with itemized cargo entries (`shipment_items`), automatic initial `CREATED` tracking event, notifications, and `SHIPMENT_CREATED` audit log inside `DB::transaction()`.
- Web users (guest and all authenticated roles) can switch between **Indonesian (`id`, default)** and **English (`en`)** via `GET /lang/{locale}`, `SetLocale` web middleware, session persistence, and `lang/id.json` + `lang/en.json` without affecting REST API JSON responses.

### 3. Shipment Lifecycle & Transition Validation
- Core lifecycle managed in `App\Services\ShipmentLifecycleService`:
  `CREATED -> BOOKED -> PICKED_UP -> IN_TRANSIT -> DELIVERED`
- Rejects invalid status transitions, prevents reverting from `DELIVERED`, and validates chronological `occurred_at` timestamps (throwing `DomainException` -> HTTP `422` in API / validation error in Web).

### 4. Append-Only Chronological Tracking Timeline
- Every milestone appends a new row to `tracking_events` (never overwriting prior history), distinguishing normal status updates from exception events and resolving `current_location` from the latest valid event.

### 5. Deterministic SLA Monitoring & Exception Management
- `App\Services\ShipmentSlaService` evaluates SLA compliance against group thresholds (**Group A: 12h**, **Group B: 18h**, **Group C: 24h**), computes `overdue_hours`, and classifies severity (`low`, `medium`, `high`).
- `shipment_exceptions` tracks operational disruptions (`CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED`, `DOCUMENTATION_ISSUE`, `sla_delay`) with severity, status (`open`, `investigating`, `resolved`), `detected_at`, and `resolved_at`.

### 6. Interactive Route Map & External Weather Feed
- **Leaflet.js + OpenStreetMap**: Renders origin port, intermediate tracking checkpoints, and destination port markers with status, timestamp, and location popups, route polylines, pan controls, and offline fallback notes.
- **Open-Meteo Weather (`MaritimeWeatherService`)**: Uses Laravel's `Http` client with configurable timeout (`5s`), 15-minute `Cache::remember`, and safe fallback responses for missing coordinates, HTTP errors, empty payloads, or timeouts—without requiring or exposing any API key.

### 7. Live Database Dashboard, Search/Filter/Sort/Pagination & Audit Trail
- Dashboard KPIs (`totalShipments`, `inTransitCount`, `deliveredCount`, `delayedCount`, `onTimeRate`, `openExceptionsCount`, `activeCarriersCount`, `totalLocationsCount`) and Group A/B/C compliance metrics are computed live from database queries.
- Web & API endpoints support keyword search, status/group/delay filters, sorting, and server-side pagination, alongside in-app notifications (`notifications`) and audit logs (`audit_logs`).

---

## System Architecture & Database ERD

CargoTrace separates HTTP routing (`routes/web.php` with `SetLocale` and `routes/api.php` in `bootstrap/app.php`), middleware (`auth`, `EnsureUserRole`, `ApiBearerAuth`), controllers (`AuthController`, `ShipmentController`, `CustomerTrackingController`, `Api\CargoTraceApiController`), domain services (`ShipmentLifecycleService`, `ShipmentSlaService`, `MaritimeWeatherService`), and Eloquent models. See the full specification in [docs/ARCHITECTURE_AND_ERD.md](docs/ARCHITECTURE_AND_ERD.md).

```mermaid
erDiagram
    USERS ||--o{ SHIPMENTS : "owns (customer_id)"
    USERS ||--o{ TRACKING_EVENTS : "records (created_by)"
    USERS ||--o{ SHIPMENT_EXCEPTIONS : "reports/resolves"
    USERS ||--o{ NOTIFICATIONS : "receives (user_id)"
    USERS ||--o{ AUDIT_LOGS : "performs (actor_id)"
    CARRIERS ||--o{ SHIPMENTS : "operates (carrier_id)"
    LOCATIONS ||--o{ SHIPMENTS : "origin/destination"
    LOCATIONS ||--o{ TRACKING_EVENTS : "checkpoint (location_id)"
    SHIPMENTS ||--o{ SHIPMENT_ITEMS : "contains"
    SHIPMENTS ||--o{ TRACKING_EVENTS : "logs"
    SHIPMENTS ||--o{ SHIPMENT_EXCEPTIONS : "raises"
    SHIPMENTS ||--o{ NOTIFICATIONS : "references"
```

---

## Tech Stack

| Component | Technology | Version / Details |
| :--- | :--- | :--- |
| **Framework** | Laravel | `^13.17` (`laravel/framework v13.44.1`) |
| **Language** | PHP | `^8.3` (Railway Production: PHP `8.4`, Local: PHP `8.5.12`) |
| **Database** | PostgreSQL / MySQL / SQLite | PostgreSQL (`pgsql` in production), MySQL (`mysql` local), SQLite (`:memory:` tests) |
| **Frontend** | Blade, Tailwind CSS, Vite | `tailwindcss ^4.0.0`, `vite ^8.0.0`, Tailwind CDN |
| **Mapping & Charts** | Leaflet.js, OpenStreetMap, Chart.js | Leaflet `1.9.4`, OSM tiles, Chart.js CDN |
| **Weather API** | Open-Meteo Forecast API | `https://api.open-meteo.com/v1/forecast` (cached 15 min, no API key required) |
| **Localization** | `SetLocale` + JSON Dictionaries | `lang/id.json` (default) & `lang/en.json` (fallback) |
| **API Auth** | Bearer Token (`ApiBearerAuth`) | SHA-256 token hash stored in `Cache` (`cargotrace:api_token:{hash}`, 24h TTL) |
| **Testing** | PHPUnit & Mockery | `phpunit/phpunit 12.5.45`, `mockery/mockery 1.6.15` |

---

## Demo Accounts

Seeded by `Database\Seeders\CargoTraceSeeder` with password **`password123`**:

| Role | Name | Email | Password |
| :--- | :--- | :--- | :--- |
| `admin` | Admin CargoTrace | `admin@cargotrace.test` | `password123` |
| `operator` | Raka Pratama (Operator) | `operator@cargotrace.test` | `password123` |
| `customer` | PT Nusantara Ekspor | `customer1@cargotrace.test` | `password123` |
| `customer` | CV Samudra Niaga | `customer2@cargotrace.test` | `password123` |

---

## Local Installation & Setup Guide

1. Clone the repository and enter the project directory:
   ```bash
   git clone https://github.com/silmyarifah26-byte/CargoTrace.git
   cd Cargo_Trace
   ```
2. Install PHP dependencies (including dev tools for PHPUnit):
   ```bash
   composer install
   ```
3. Copy `.env.example` to `.env` and generate the application key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
4. Configure your database (`sqlite`, `mysql`, or `pgsql`) in `.env`, then run migrations and seed demo data:
   ```bash
   php artisan migrate:fresh --seed
   ```
5. Start the local development server:
   ```bash
   php artisan serve
   ```

---

## REST API Documentation

Import [docs/CargoTrace.postman_collection.json](docs/CargoTrace.postman_collection.json) into Postman. Protected routes require `Authorization: Bearer <token>` and `Accept: application/json`.

### Authentication & Profile
- `POST /api/register` — Register a new user and issue a Bearer token (`201`)
- `POST /api/login` — Authenticate and issue a Bearer token (`200` / `401`)
- `POST /api/logout` — Revoke the active Bearer token (`200`)
- `GET /api/user` — Return the authenticated user profile (`200`)

### Shipments & Tracking
- `GET /api/shipments` — List shipments with `status`, `group_code`, `search`, and pagination (role-scoped)
- `POST /api/shipments` — Create shipment (`admin` / `operator`, `201`)
- `GET /api/shipments/{shipment}` — Show shipment details & `sla_evaluation` (`200` / `403` / `404`)
- `PUT` / `PATCH /api/shipments/{shipment}` — Update shipment & re-evaluate SLA (`admin` / `operator`, `200`)
- `DELETE /api/shipments/{shipment}` — Delete shipment (`admin`, `200`)
- `GET /api/shipments/{shipment}/tracking` — List chronological tracking events (`200`)
- `POST /api/shipments/{shipment}/tracking` — Record tracking milestone (`admin` / `operator`, `201` / `422`)

### Carriers, Locations & Exceptions
- `GET /api/carriers` & `POST /api/carriers` — List or create carriers (`POST` requires `admin`)
- `GET /api/locations` & `POST /api/locations` — List (`?search=`) or create ports (`POST` requires `admin`)
- `GET /api/shipments/{shipment}/exceptions` — List shipment exceptions
- `POST /api/shipments/{shipment}/exceptions` — Report exception (`admin` / `operator`, `201`)
- `PATCH /api/exceptions/{exception}` — Update exception status (`open`, `investigating`, `resolved`) (`admin` / `operator`, `200`)

---

## Hosting & Production Deployment (Railway)

- **Live URL**: https://cargotraceproject-production.up.railway.app
- **Build & Runtime (`railway.toml`)**: Built with `nixpacks` (`composer install --no-dev --no-interaction --optimize-autoloader`), PHP 8.4 extensions (`pdo_pgsql`, `pgsql`, `pdo_mysql`, `mbstring`, `xml`, `curl`), and served via `php -S 0.0.0.0:${PORT:-8080} -t public`.
- **Production Database (PostgreSQL)**: Uses `DB_CONNECTION=pgsql` on Railway PostgreSQL to avoid MySQL 8 `caching_sha2_password` handshake issues on PHP 8.4, with `SESSION_DRIVER=database` and `CACHE_STORE=database`.
- **Required Environment Variables**: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL=https://cargotraceproject-production.up.railway.app`, `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=en`, and Railway `DB_*` credentials (never commit `.env`).

---

## Automated Testing

Run the full PHPUnit test suite (with SQLite `:memory:` configured in `phpunit.xml`):

```bash
php artisan test
```

Feature & unit test suites in `tests/`:
- `tests/Feature/ExampleTest.php` & `tests/Unit/ExampleTest.php`: Root redirect and baseline sanity checks.
- `tests/Feature/CargoTraceApiAndLifecycleTest.php`: API auth (`401`/`200`), customer isolation (`403`), and SLA breach auto-exception lifecycle.
- `tests/Feature/LocaleSwitchingTest.php`: Guest & 3-role `ID <-> EN` switching, invalid locale `404`, and REST API isolation.
- `tests/Feature/ShipmentCreationTest.php`: Web shipment creation (`admin`/`operator`), item persistence, `audit_logs`, customer `403`, and business rule validation.
- `tests/Feature/ComprehensiveAuditTest.php`: Seeder verification, web RBAC across all roles, invalid lifecycle & `occurred_at` rejection (`422`/web errors), append-only tracking events, deterministic SLA Group A/B/C & severity evaluation, `MaritimeWeatherService` fault tolerance (`Http::fake`), search/filter/sort/pagination, full API CRUD, and `/up` healthcheck.

---

## Known Limitations & Future Work

- **Limitations**: Map tiles and Open-Meteo forecasts depend on external network reachability (protected by offline/timeout fallbacks); vessel updates are recorded manually rather than ingested from live AIS satellite feeds; API tokens stored in `Cache` are invalidated if `cache:clear` is executed.
- **Future Work**: Real-time AIS vessel tracking integration, email/webhook SLA breach alerts, and automated port geocoding.

---

## Third-Party Attribution

- **Laravel Framework** (`laravel/framework`, MIT License) — Backend MVC framework, ORM, migrations, validation, and testing tools.
- **Tailwind CSS** (`tailwindcss`, MIT License) — Utility-first CSS framework for responsive UI components.
- **Leaflet.js** (`v1.9.4`, BSD-2-Clause License) — Interactive maritime route map rendering.
- **OpenStreetMap** (`© OpenStreetMap contributors`) — Public geospatial map tile provider.
- **Open-Meteo API** (`https://api.open-meteo.com/v1/forecast`) — Open meteorological forecast API for destination port weather context.
- **Chart.js** (MIT License) — Frontend charting library included in the main layout.

---

## Author & Course Info

- **Author**: Silmy Arifah (`silmyarifah26-byte`, NIM: `250180096`)
- **Course**: Web Programming 2
- **Program**: Information Systems — Universitas Malikussaleh
