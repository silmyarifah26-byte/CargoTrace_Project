# CargoTrace — System Architecture, ERD & Data Dictionary

## 1. System Architecture Diagram

CargoTrace separates HTTP routing, authentication/role/locale middleware, controllers, domain services, and Eloquent persistence so business rules remain testable and independent of presentation layers.

```mermaid
flowchart LR
    Client["Web Browser / REST API Client"]
    Routes["routes/web.php & routes/api.php"]
    MW["Middleware: auth, SetLocale (web only), EnsureUserRole (role), ApiBearerAuth (api.auth)"]
    Ctrl["Controllers: AuthController, ShipmentController, CustomerTrackingController, Api\\CargoTraceApiController"]
    Svc["Service Layer: ShipmentLifecycleService, ShipmentSlaService, MaritimeWeatherService"]
    Model["Eloquent Models & Migrations (PostgreSQL / MySQL / SQLite)"]
    DB[("Relational Database")]
    Ext["External Services: Open-Meteo API & OpenStreetMap Tiles"]

    Client --> Routes --> MW --> Ctrl --> Svc --> Model --> DB
    Svc --> Ext
    Client --> Ext
```

### Layer Responsibilities
- **Routes & Middleware (`bootstrap/app.php`)**: Separates session-based web routes (`routes/web.php` with `SetLocale`, `auth`, and `EnsureUserRole`) from stateless Bearer-token JSON endpoints (`routes/api.php` under `/api` protected by `ApiBearerAuth`), plus healthcheck `/up` and JSON exception rendering on `api/*`.
- **Controllers (`app/Http/Controllers/`)**: Handles request validation, server-side authorization checks, and HTML/JSON response formatting (`AuthController`, `ShipmentController`, `CustomerTrackingController`, `Api\CargoTraceApiController`).
- **Service Layer (`app/Services/`)**: Encapsulates status lifecycle validation (`ShipmentLifecycleService`), deterministic SLA/delay evaluation (`ShipmentSlaService`), and external weather retrieval with caching/timeout/fallback (`MaritimeWeatherService`).
- **Models & Persistence (`app/Models/`, `database/migrations/`)**: Eloquent ORM models backed by 12 relational migrations and `CargoTraceSeeder`.

---

## 2. Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ SHIPMENTS : "owns (customer_id)"
    USERS ||--o{ TRACKING_EVENTS : "records (created_by)"
    USERS ||--o{ SHIPMENT_EXCEPTIONS : "reports (reported_by)"
    USERS ||--o{ SHIPMENT_EXCEPTIONS : "resolves (resolved_by)"
    USERS ||--o{ NOTIFICATIONS : "receives (user_id)"
    USERS ||--o{ AUDIT_LOGS : "performs (actor_id)"
    CARRIERS ||--o{ SHIPMENTS : "operates (carrier_id)"
    LOCATIONS ||--o{ SHIPMENTS : "origin (origin_location_id)"
    LOCATIONS ||--o{ SHIPMENTS : "destination (destination_location_id)"
    LOCATIONS ||--o{ TRACKING_EVENTS : "checkpoint (location_id)"
    SHIPMENTS ||--o{ SHIPMENT_ITEMS : "contains (shipment_id)"
    SHIPMENTS ||--o{ TRACKING_EVENTS : "logs (shipment_id)"
    SHIPMENTS ||--o{ SHIPMENT_EXCEPTIONS : "raises (shipment_id)"
    SHIPMENTS ||--o{ NOTIFICATIONS : "references (shipment_id)"

    USERS {
        bigint id PK
        string name
        string email UK
        string role
        string password
        timestamps created_at_updated_at
    }

    CARRIERS {
        bigint id PK
        string code UK
        string name
        string contact_email
        string contact_phone
        boolean is_active
        timestamps created_at_updated_at
    }

    LOCATIONS {
        bigint id PK
        string code UK
        string name
        string city
        string country
        decimal latitude
        decimal longitude
        timestamps created_at_updated_at
    }

    SHIPMENTS {
        bigint id PK
        string shipment_number UK
        bigint customer_id FK
        bigint carrier_id FK
        bigint origin_location_id FK
        bigint destination_location_id FK
        string group_code
        int delay_threshold_hours
        string cargo_type
        decimal weight_kg
        decimal volume_m3
        timestamp expected_departure_at
        timestamp expected_arrival_at
        timestamp estimated_arrival_at
        timestamp delivered_at
        string current_status
        boolean is_delayed
        int delay_hours
        string delay_severity
        text delay_reason
        timestamps created_at_updated_at
    }

    SHIPMENT_ITEMS {
        bigint id PK
        bigint shipment_id FK
        string sku
        string item_name
        int quantity
        decimal weight_kg
        decimal declared_value
        timestamps created_at_updated_at
    }

    TRACKING_EVENTS {
        bigint id PK
        bigint shipment_id FK
        bigint location_id FK
        bigint created_by FK
        string status
        string event_type
        string location_label
        decimal latitude
        decimal longitude
        text description
        timestamp occurred_at
        timestamps created_at_updated_at
    }

    SHIPMENT_EXCEPTIONS {
        bigint id PK
        bigint shipment_id FK
        bigint reported_by FK
        bigint resolved_by FK
        string exception_type
        string severity
        string status
        text notes
        timestamp detected_at
        timestamp resolved_at
        timestamps created_at_updated_at
    }

    NOTIFICATIONS {
        bigint id PK
        bigint user_id FK
        bigint shipment_id FK
        string title
        text message
        string type
        timestamp read_at
        timestamps created_at_updated_at
    }

    AUDIT_LOGS {
        bigint id PK
        bigint actor_id FK
        string action
        string entity_type
        bigint entity_id
        json metadata
        timestamp created_at
    }
```

### Cardinality & Relationship Summary
- **`users` -> `shipments` (`1:N`)**: One customer user can own many shipments; each shipment belongs to one customer (`customer_id`, `cascadeOnDelete`).
- **`carriers` -> `shipments` (`1:N`)**: One carrier operates many shipments (`carrier_id`, `restrictOnDelete`).
- **`locations` -> `shipments` (`1:N` twice)**: Separate foreign keys (`origin_location_id` and `destination_location_id`, `restrictOnDelete`) link each shipment to its departure and arrival ports without duplicating location master data.
- **`shipments` -> `shipment_items` (`1:N`)**: One shipment can contain multiple itemized cargo entries (`shipment_id`, `cascadeOnDelete`).
- **`shipments` -> `tracking_events` (`1:N`)**: Tracking checkpoints are stored as append-only historical records (`cascadeOnDelete`) linked optionally to `locations` (`location_id`) and `users` (`created_by`).
- **`shipments` -> `shipment_exceptions` (`1:N`)**: A shipment can have multiple operational exceptions (`open`, `investigating`, `resolved`) tracked independently from normal voyage statuses, referencing reporter (`reported_by`) and resolver (`resolved_by`) users.
- **`users` -> `notifications` & `audit_logs` (`1:N`)**: Stores user-specific operational alerts (`read_at` read marker) and immutable audit trails (`created_at` without `updated_at`) for key mutations.

---

## 3. Data Dictionary (Actual Tables from `database/migrations/`)

| Table | Key Columns | Constraints & Indexes | Purpose |
| :--- | :--- | :--- | :--- |
| `users` | `id`, `name`, `email`, `password`, `role` | `PK(id)`, `UNIQUE(email)`, `INDEX(role)` | Stores system accounts with `admin`, `operator`, and `customer` roles. |
| `carriers` | `id`, `code`, `name`, `contact_email`, `contact_phone`, `is_active` | `PK(id)`, `UNIQUE(code)` | Master list of maritime carriers/shipping lines. |
| `locations` | `id`, `code`, `name`, `city`, `country`, `latitude`, `longitude` | `PK(id)`, `UNIQUE(code)`, `INDEX(country, city)` | Port and terminal master data with geospatial coordinates for Leaflet maps and weather lookups. |
| `shipments` | `id`, `shipment_number`, `customer_id`, `carrier_id`, `origin_location_id`, `destination_location_id`, `group_code`, `delay_threshold_hours`, `current_status`, `cargo_type`, `weight_kg`, `volume_m3`, `expected_departure_at`, `expected_arrival_at`, `estimated_arrival_at`, `delivered_at`, `is_delayed`, `delay_hours`, `delay_severity`, `delay_reason` | `PK(id)`, `UNIQUE(shipment_number)`, `FK` to `users`, `carriers`, `locations`, `INDEX(current_status, is_delayed)`, `INDEX(group_code, carrier_id)` | Core shipment record holding SLA parameters, schedule timestamps, and current lifecycle state. |
| `shipment_items` | `id`, `shipment_id`, `sku`, `item_name`, `quantity`, `weight_kg`, `declared_value` | `PK(id)`, `FK(shipment_id)` | Line-item cargo breakdown per shipment. |
| `tracking_events` | `id`, `shipment_id`, `location_id`, `created_by`, `status`, `event_type`, `location_label`, `latitude`, `longitude`, `description`, `occurred_at` | `PK(id)`, `FK` to `shipments`, `locations`, `users`, `INDEX(shipment_id, occurred_at)` | Chronological, append-only voyage milestones and checkpoint history. |
| `shipment_exceptions` | `id`, `shipment_id`, `reported_by`, `resolved_by`, `exception_type`, `severity`, `status`, `notes`, `detected_at`, `resolved_at` | `PK(id)`, `FK` to `shipments`, `users`, `INDEX(shipment_id, status)`, `INDEX(exception_type)` | Tracks operational disruptions (`CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED`, `DOCUMENTATION_ISSUE`, `sla_delay`) and resolution lifecycle. |
| `notifications` | `id`, `user_id`, `shipment_id`, `title`, `message`, `type`, `read_at` | `PK(id)`, `FK` to `users`, `shipments`, `INDEX(user_id, read_at)` | In-app operational and SLA alert notifications. |
| `audit_logs` | `id`, `actor_id`, `action`, `entity_type`, `entity_id`, `metadata`, `created_at` | `PK(id)`, `FK(actor_id)`, `INDEX(entity_type, entity_id)`, `INDEX(created_at)` | Records who performed critical state changes and when. |

---

## 4. Key Engineering & Design Decisions

1. **Append-Only Tracking History**: New checkpoints insert rows into `tracking_events` instead of overwriting previous records, preserving a complete audit trail for customer timelines and delay investigations.
2. **Service-Layer Isolation**: Lifecycle transitions (`ShipmentLifecycleService`), SLA threshold checks (`ShipmentSlaService`), and external weather queries (`MaritimeWeatherService`) live in dedicated services so Web and REST API controllers share identical business rules.
3. **Configurable SLA Thresholds per Group**: Storing `group_code` (`A`, `B`, `C`) and `delay_threshold_hours` (`12`, `18`, `24`) per shipment allows deterministic SLA evaluation without hardcoding a single global constant.
4. **Resilient Weather Integration**: `MaritimeWeatherService` uses Laravel's `Http` client with 15-minute caching, request timeout limits, and graceful fallback output so shipment pages remain usable even when external APIs fail or coordinates are absent.
5. **Server-Side Authorization**: Ownership and role checks are enforced on backend routes and API controllers (`EnsureUserRole`, `ApiBearerAuth`, and ownership queries), rather than relying on UI-level hiding.

---

## 5. Third-Party Attribution

- **Laravel & PHP**: Application framework, routing, Eloquent ORM, migrations, and PHPUnit testing harness.
- **Tailwind CSS**: Utility-first styling for web views and operational dashboards.
- **Leaflet.js & OpenStreetMap**: Interactive map rendering and map tiles (`© OpenStreetMap contributors`).
- **Open-Meteo API**: Free meteorological forecast endpoint used for port/destination weather context.
- **Chart.js**: Frontend charting library included in the main web layout.
