# TahoService

Tachograph service management web application built with Laravel 12. Clients book a service for their vehicle, technicians record diagnostics and repairs (including seal number and spare parts used), and administrators manage users and parts inventory and view summary reports.

**Live demo:** https://tahoservice.onrender.com (sign-in details are in [Demo accounts](#demo-accounts))

The demo runs on free tiers. The first request after a period of inactivity can take up to a minute while the service wakes up, and it can be suspended temporarily when the monthly free-hour quota of the hosting account is used up.

## Contents

- [What it does](#what-it-does)
- [Tech stack](#tech-stack)
- [Project structure](#project-structure)
- [Architecture](#architecture)
- [Data model](#data-model)
- [Roles and permissions](#roles-and-permissions)
- [Routes](#routes)
- [Authentication flow](#authentication-flow)
- [Demo accounts](#demo-accounts)
- [Running locally](#running-locally)
- [Tests](#tests)
- [Deployment](#deployment)
- [Key technical decisions and trade-offs](#key-technical-decisions-and-trade-offs)
- [Known limitations](#known-limitations)

## What it does

The application is server-rendered (Blade) and has three roles, stored in `users.role`: `klijent` (client), `serviser` (technician) and `administrator`. The UI is in Serbian.

**Client**
- Registers (self-registration always creates a client) and logs in.
- Books a service request: picks an existing vehicle or enters a new one (registration, brand, model), chooses analog or digital tachograph, desired date, phone and an optional description.
- Lists their own requests (status filter, 10 per page) and opens request details.
- Edits their profile and changes their password.

**Technician**
- Dashboard with counts of pending requests, requests in diagnostics and low-stock parts (quantity of 2 or less), plus a list of open requests.
- Lists all requests with a status filter.
- Records a diagnostic for a request. This sets the request status to `zavrsena_dijagnostika` and assigns the technician to it.
- Records a repair: work done, optional seal number and the parts used. This is accepted only for a request whose diagnostic is finished, rejects a part quantity that exceeds the stock, and otherwise decrements the stock and sets the status to `zavrseno`, all in one database transaction.
- Lists diagnostics that are awaiting repair and all repairs, opens repair details, and views the parts inventory (read-only).

**Administrator**
- Dashboard with counts of scheduled and completed requests, low-stock parts and registered clients.
- Creates, edits and deletes users and assigns roles.
- Creates, edits and deletes parts (search by name or code).
- Reports page for a date range: total requests, completed repairs, average processing time and the five most-used parts. The page has a Print button that opens the browser print dialog.

**Not implemented:** PDF sealing certificates. The `repairs` table has a `pdf_path` column, but nothing in the code writes or reads it and there is no PDF library in `composer.json`. See [Known limitations](#known-limitations).

## Tech stack

| Layer | Technology |
|---|---|
| Language | PHP `^8.2` (`composer.json`); the Docker image uses PHP 8.3 |
| Framework | Laravel 12 |
| Authentication | Laravel Breeze controllers and routes (session-based) with custom login and register views |
| Persistence | Eloquent ORM. PostgreSQL in production, MariaDB/MySQL by default locally (`.env.example`), in-memory SQLite for tests |
| Frontend | Blade templates with hand-written CSS inside the layouts. Vite, Tailwind 3 and Alpine.js come from the Breeze scaffold and are used only by the Breeze guest-layout pages (password reset screens) |
| Scaffolding | Laravel Blueprint (`draft.yaml`) generated the first models, migrations and factories; the factories and tests were later rewritten by hand |
| Testing | PHPUnit 11 feature tests against in-memory SQLite, see [Tests](#tests) |
| Hosting | Render (Docker web service, free plan) and Supabase (PostgreSQL, free plan) |
| CI/CD | None. The only workflow is a scheduled keep-alive ping, see [Deployment](#deployment) |

## Project structure

```
app/Http/Controllers/     Resource-style controllers and the Breeze auth controllers
app/Http/Middleware/      CheckRole (role gate), SetLocale (sr/en from session)
app/Http/Requests/        Auth/LoginRequest (login throttling); controllers validate inline
app/Models/               User, Vehicle, ServiceRequest, Diagnostic, Repair, Part, RepairPart
bootstrap/app.php         Routing, middleware alias "role", trusted proxies
database/                 Migrations, factories, DatabaseSeeder
lang/{sr,en}/app.php      Translation strings
resources/views/          Blade views (layouts/app.blade.php is the main layout)
routes/web.php            Application routes (routes/auth.php holds the Breeze ones)
tests/                    PHPUnit feature tests, see "Tests"
Dockerfile, render.yaml   Render deployment
nixpacks.toml             Left over from an earlier Railway deployment, not used by Render
draft.yaml                Blueprint draft (out of date, see Known limitations)
.github/workflows/        keep-alive.yml
```

## Architecture

```mermaid
flowchart LR
    U["Browser"] -->|HTTPS| R["Render web service<br/>Docker image, php -S on :8000"]
    subgraph App["Laravel 12 application"]
        RT["routes/web.php"] --> MW["auth + role middleware<br/>CheckRole"]
        MW --> C["Controllers"]
        C --> M["Eloquent models"]
        C --> V["Blade views"]
    end
    R --> RT
    M --> DB[("PostgreSQL<br/>Supabase")]
    GH["GitHub Actions<br/>keep-alive.yml"] -->|"GET /health every 5 min"| R
```

It is a conventional server-rendered MVC application: a request goes through the route group's `auth` and `role:` middleware, then a controller that validates inline and reads or writes through Eloquent, and returns a Blade view. There is no service layer, no policies and no JSON API (`routes/api.php` is empty).

`GET /health` runs `select 1` and returns 503 when the database is unreachable. The keep-alive workflow calls it so the request also touches the database (the comment in `routes/web.php` says this is to stop the free Supabase project from pausing). Laravel's built-in `/up` endpoint is enabled as well.

Locally the same application runs with `php artisan serve` against a local MariaDB/MySQL server instead of Render and Supabase.

## Data model

Domain tables, taken from the migrations in `database/migrations/`:

| Table | Purpose | Notable columns |
|---|---|---|
| `users` | All accounts | `email` (unique), `role` enum `klijent`/`serviser`/`administrator` (default `klijent`), `phone` (nullable) |
| `vehicles` | A client's vehicles | `user_id` (FK), `registration`, `brand`, `model` (nullable) |
| `service_requests` | A booked service | `user_id` (client), `vehicle_id`, `serviser_id` (nullable, FK to `users`), `tachograph_type` enum `analogni`/`digitalni`, `desired_date`, `status` |
| `diagnostics` | Diagnostic result for a request | `service_request_id` (FK), `problem_description`, `diagnostic_results`, `recommended_work` (nullable) |
| `repairs` | Repair record for a request | `service_request_id` (FK), `work_done`, `seal_number` (nullable), `pdf_path` (nullable, unused) |
| `parts` | Spare parts inventory | `code` (unique), `name`, `supplier` (nullable), `quantity` (default 0) |
| `repair_parts` | Parts used in a repair | `repair_id` (FK), `part_id` (FK), `quantity_used` |

Laravel's own tables are also created: `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` and `failed_jobs`.

```mermaid
erDiagram
    users ||--o{ vehicles : "owns"
    users ||--o{ service_requests : "books as client"
    users |o--o{ service_requests : "handles as technician"
    vehicles ||--o{ service_requests : "is serviced in"
    service_requests ||--o{ diagnostics : "has"
    service_requests ||--o{ repairs : "has"
    repairs ||--o{ repair_parts : "uses"
    parts ||--o{ repair_parts : "is used in"

    users {
        bigint id PK
        string name
        string surname
        string email UK
        string password
        string phone
        enum role
    }
    vehicles {
        bigint id PK
        bigint user_id FK
        string registration
        string brand
        string model
    }
    service_requests {
        bigint id PK
        bigint user_id FK
        bigint vehicle_id FK
        bigint serviser_id FK
        enum tachograph_type
        text description
        datetime desired_date
        string phone
        enum status
    }
    diagnostics {
        bigint id PK
        bigint service_request_id FK
        text problem_description
        text diagnostic_results
        text recommended_work
    }
    repairs {
        bigint id PK
        bigint service_request_id FK
        text work_done
        string seal_number
        string pdf_path
    }
    parts {
        bigint id PK
        string name
        string code UK
        string supplier
        int quantity
    }
    repair_parts {
        bigint id PK
        bigint repair_id FK
        bigint part_id FK
        int quantity_used
    }
```

Things to know about the schema:

- Foreign keys are declared with `constrained()` and no cascade rules, so the database refuses to delete a user, vehicle or part that is still referenced.
- Nothing at database level limits a request to one diagnostic or one repair. `RepairController` only accepts a repair for a request in `zavrsena_dijagnostika` and then moves it to `zavrseno`, so in practice a request gets one repair. Diagnostics are guarded in the same way: `DiagnosticController` only accepts one for a request in `zakazano`, which it then moves to `zavrsena_dijagnostika`.
- Eloquent relations are defined for `User` (vehicles, serviceRequests, assignedServiceRequests), `Vehicle`, `ServiceRequest` (user, vehicle, serviser), `Diagnostic`, `Repair`, `RepairPart` and `Part`. `ServiceRequest` has no `diagnostics()` or `repairs()` relation.
- `DatabaseSeeder` creates demo data: 5 users, 4 vehicles, 5 parts, 6 service requests, 4 diagnostics, 2 repairs and 3 repair-part rows.

### Request status lifecycle

```mermaid
stateDiagram-v2
    [*] --> zakazano : client books a service
    zakazano --> zavrsena_dijagnostika : technician saves a diagnostic and is assigned
    zavrsena_dijagnostika --> zavrseno : technician saves a repair (only from this status), stock is decremented
    zavrseno --> [*]
```

The `status` enum also contains `u_popravci` (in repair), but no code path sets it. The status names are the ones in the migration; `draft.yaml` still lists an older set.

## Roles and permissions

Access is enforced per route group in `routes/web.php` with the `auth` middleware plus a `role:` middleware (alias for `App\Http\Middleware\CheckRole`). An unauthenticated request is redirected to `/login`; an authenticated user with the wrong role gets HTTP 403. There are no policies or gates. Row-level rules live in the controllers: clients only see their own requests (`index` filters, `show` returns 403 for someone else's request) and can only book with a vehicle they own.

| Capability | Client | Technician | Administrator |
|---|---|---|---|
| Book a service request | Yes | No | No |
| List service requests | Own only | All | All |
| Open a service request | Own only (403 otherwise) | Yes | Yes |
| Record diagnostics | No | Yes | No |
| Record and view repairs | No | Yes | No |
| View parts inventory | Route allows it (no link in the client menu) | Yes (read-only) | Yes |
| Create, edit, delete parts | No | No | Yes |
| Manage users and roles | No | No | Yes |
| View reports | No | No | Yes |
| Edit own profile and password | Yes | Yes | Yes |

Role changes are only possible through the administrator's user management; self-registration and the profile form never change the role.

## Routes

The application has no JSON API. Every route returns a rendered page or a redirect. Browser forms rely on Laravel's CSRF protection.

| Method | Path | Access | Description |
|---|---|---|---|
| GET | `/health` | Public | Runs `select 1`; returns `ok` (200) or `db unavailable` (503) |
| GET | `/up` | Public | Laravel's built-in health check |
| GET | `/` | Public | Redirects to the user's dashboard, or to `/login` when logged out |
| GET, POST | `/register` | Guest | Client registration |
| GET, POST | `/login` | Guest | Login, redirects to the role's dashboard |
| GET, POST | `/forgot-password` | Guest | Request a password reset link |
| GET, POST | `/reset-password/{token}`, `/reset-password` | Guest | Reset the password |
| POST | `/logout` | Authenticated | Log out |
| GET, POST | `/verify-email`, `/verify-email/{id}/{hash}`, `/email/verification-notification` | Authenticated | Breeze email-verification routes (verification is not enforced) |
| GET, POST | `/confirm-password` | Authenticated | Breeze password confirmation |
| PUT | `/password` | Authenticated | Breeze password update (the profile page uses `/profile/password`) |
| GET | `/service-requests` | Any role | Own requests for clients, all requests for staff; `?status=` filter, 10 per page |
| GET | `/service-requests/{id}` | Any role | Request details; a client gets 403 for a request that is not theirs |
| GET | `/parts` | Any role | Inventory list; `?search=` matches name or code |
| GET, PUT | `/profile` | Any role | View and update own profile |
| PUT | `/profile/password` | Any role | Change own password (requires the current one) |
| GET | `/locale/{sr\|en}` | Any role | Stores the locale in the session; any other value returns 400 |
| GET | `/dashboard/klijent` | Client | Client dashboard |
| GET, POST | `/service-requests/create`, `/service-requests` | Client | Book a service request; an existing `vehicle_id` must belong to the client |
| GET | `/dashboard/serviser` | Technician | Technician dashboard |
| GET | `/diagnostics` | Technician | Diagnostics of requests awaiting repair |
| GET | `/diagnostics/{serviceRequest}/create` | Technician | Diagnostic form for a request |
| POST | `/diagnostics` | Technician | Save diagnostic, set status, assign technician |
| GET | `/repairs`, `/repairs/{repair}` | Technician | Repair list and details |
| GET | `/repairs/{serviceRequest}/create` | Technician | Repair form for a request |
| POST | `/repairs` | Technician | In one transaction: check status and stock, save repair, decrement stock, set status to `zavrseno` |
| GET | `/dashboard/admin` | Administrator | Administrator dashboard |
| GET, POST | `/parts/create`, `/parts` | Administrator | Create a part |
| GET, PUT/PATCH, DELETE | `/parts/{part}/edit`, `/parts/{part}` | Administrator | Edit, update and delete a part |
| GET | `/users` | Administrator | User list; `?search=` matches name, surname or email |
| GET, POST | `/users/create`, `/users` | Administrator | Create a user |
| GET, PUT/PATCH, DELETE | `/users/{user}/edit`, `/users/{user}` | Administrator | Edit, update and delete a user |
| GET | `/reports` | Administrator | Reports; `?date_from=` and `?date_to=` |

## Authentication flow

Authentication is session-based, using Laravel's `web` guard and the Breeze controllers.

```mermaid
sequenceDiagram
    participant B as Browser
    participant L as LoginRequest
    participant G as Session guard
    B->>L: POST /login with email, password and CSRF token
    L->>L: Throttle check, 5 failed attempts per email and IP
    L->>G: Auth::attempt
    alt valid credentials
        G-->>B: Regenerate session, redirect to the role dashboard
    else invalid credentials
        G-->>B: Back to /login with an error
    end
    B->>G: Later requests carry the session cookie
    G->>G: auth middleware, then CheckRole for the route group
```

- **Registration** (`POST /register`) validates name, surname, a unique lowercase email, a confirmed password (`Password::defaults()`) and an optional phone. It always creates a `klijent`, hashes the password with bcrypt, logs the user in and redirects to the client dashboard.
- **Login** redirects by role: technician to `/dashboard/serviser`, administrator to `/dashboard/admin`, everyone else to `/dashboard/klijent`.
- **Logout** (`POST /logout`) invalidates the session and regenerates the CSRF token.
- **Sessions** are stored in the database locally (`.env.example`) and on the container's disk in production (`render.yaml`).
- **Password change** on the profile page requires the current password and a new one of at least 8 characters.
- **Password reset and email verification** routes exist from Breeze, but the `User` model does not implement `MustVerifyEmail`, and no mail transport is configured in production (the mailer defaults to `log`), so no emails are delivered there.

## Demo accounts

The seeder creates five accounts (the other two are a second client and a second technician, `serviser2@tahoservis.com`); these three are the ones to use, on the live demo and on a freshly seeded local database:

| Role | Email | Password |
|---|---|---|
| Client | `klijent@tahoservis.com` | `password123` |
| Technician | `serviser@tahoservis.com` | `password123` |
| Administrator | `admin@tahoservis.com` | `password123` |

These credentials are public and the data behind them is demo data, so do not enter anything real. `DatabaseSeeder` runs on every container start and resets these accounts (name, phone, role and password) to the values above, which means a password changed through the profile page is reverted at the next restart. Other data, such as requests and parts created through the UI, is not reset and can be changed by anyone who signs in.

## Running locally

Prerequisites: PHP 8.2 or newer with the usual Laravel extensions and a PDO driver for your database, Composer 2, Node.js 20 or newer, and a MariaDB or MySQL server. The install, migrate, seed, build and serve steps below were run on PHP 8.2.12 and Node 24 (the database steps against SQLite).

```bash
git clone https://github.com/vukasinriznic/tahoservice.git
cd tahoservice

composer install
cp .env.example .env
php artisan key:generate

# Create an empty database named tahoservice (or change DB_DATABASE) and
# adjust DB_USERNAME and DB_PASSWORD in .env, then:
php artisan migrate --seed

npm ci && npm run build
php artisan serve
```

Open http://localhost:8000. The seeder creates the accounts listed in [Demo accounts](#demo-accounts) plus sample vehicles, parts and requests; see `database/seeders/DatabaseSeeder.php`. Running the seeder again is safe: users are updated by email and the remaining data is only created when no service requests exist yet.

`npm run build` is only needed for the Breeze password-reset pages, which load Vite assets. Without a build they return a 500 error ("Vite manifest not found"); the rest of the application uses inline CSS.

To try the application without a database server, create an empty file, set `DB_CONNECTION=sqlite` and `DB_DATABASE` to its absolute path in `.env`, and run `php artisan migrate --seed`. Migrations, seeding, the public pages and the reports page were checked this way.

### Environment variables

| Variable | Local default (`.env.example`) | Production (`render.yaml` and Render dashboard) |
|---|---|---|
| `APP_ENV`, `APP_DEBUG` | `local`, `true` | `production`, `false` |
| `APP_KEY` | generated by `php artisan key:generate` | set in the dashboard, see [Deployment](#deployment) |
| `DB_CONNECTION` | `mariadb` | `pgsql` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `127.0.0.1`, `3306`, `tahoservice`, `root`, empty | not used; `DB_URL` is set as a secret in the dashboard |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database`, `database`, `database` | `file`, `file`, `sync` |
| `LOG_CHANNEL` | `stack` | `stderr` |
| `MAIL_MAILER` | `log` | not set (defaults to `log`) |

## Tests

```bash
php artisan test
```

All 91 tests pass (323 assertions, about 10 seconds), measured on PHP 8.2.12 with PHPUnit 11.5. They use an in-memory SQLite database (`phpunit.xml`), so they do not touch your local database. They need the `.env` and `APP_KEY` from the [Running locally](#running-locally) steps (without a `.env` file `artisan test` prints a warning for every test), but not an `npm run build`: the test base class disables Vite.

| File | Tests | What it covers |
|---|---|---|
| `RoleAccessTest` | 17 | Every role against 15 pages (guest redirect, 200 or 403), plus technician and client attempts at admin and technician actions |
| `ServiceRequestAccessTest` | 5 | A client opens only their own request, staff open any, the client list is filtered |
| `ServiceRequestBookingTest` | 5 | Booking with an own, foreign, missing or new vehicle; only clients can book |
| `DiagnosticWorkflowTest` | 6 | Saving a diagnostic assigns the technician and sets the status; rejected unless the request is `zakazano`; validation; the diagnostics list |
| `ClientDashboardTest` | 1 | Active and completed counts on the client dashboard |
| `SeederTest` | 2 | One demo account per role, the second technician, no non-demo accounts |
| `RepairWorkflowTest` | 8 | Stock decrement, rollback of the whole repair on insufficient stock, status precondition, no second repair, role restriction |
| `ReportTest` | 6 | Average processing time, completed and total counts, active technicians by `serviser_id`, most-used parts, admin only |
| `PartManagementTest`, `UserManagementTest` | 4 + 4 | Administrator CRUD, validation (unique code, role values), search |
| `ProfileTest` | 7 | Profile and password update, unique email, role cannot be changed |
| `Auth/*` | 18 | Login (redirect by role, wrong password), registration (always a client), password reset, password update, password confirmation, email verification |
| `HomeRedirectTest`, `Unit/ExampleTest` | 3 + 1 | `/` redirects, `/health` |

Limits of the suite:

- It runs on SQLite only. The application runs on PostgreSQL in production and is meant for MariaDB/MySQL locally, so database-specific behaviour (for example the row locks used when saving a repair, which SQLite ignores) is not exercised. The reports page in particular should be opened once on the production database after a deploy.
- Nothing is tested end to end in a browser, and there is no test for the Docker image, the locale route or the technician and administrator dashboards.
- The tests are not run automatically: the only workflow is the keep-alive ping.

## Deployment

The live demo is a Render web service defined in `render.yaml` (`runtime: docker`, `plan: free`) with PostgreSQL hosted on Supabase (free plan).

**What `render.yaml` sets:** `APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=pgsql`, `LOG_CHANNEL=stderr`, `SESSION_DRIVER=file`, `CACHE_STORE=file` and `QUEUE_CONNECTION=sync`.

**What is only configured in the Render dashboard** (so it is not in the repository):
- `DB_URL`, the PostgreSQL connection string, kept as a secret.
- `APP_KEY`. `render.yaml` declares `generateValue: true`, but the random string Render generates is not a valid Laravel key (the app fails with "Unsupported cipher or incorrect key length"). Production uses a key from `php artisan key:generate --show` entered in the dashboard.

### Docker image

The `Dockerfile` is a single-stage image based on `php:8.3-cli`:

1. Installs `pdo_pgsql`, `pdo_mysql`, `mbstring`, `zip`, `xml` and `bcmath`, Composer and Node.js 20.
2. Runs `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build`.
3. Clears the config, route and view caches.
4. At container start it runs `migrate --force` and `db:seed --force` (each limited to 90 seconds), `storage:link` and `optimize`, then serves the app with PHP's built-in server: `php -S 0.0.0.0:8000 -t public`.

Every preparation step ends in `|| true`, so the container still starts and shows an error page when the database is unreachable instead of Render waiting forever for an open port. The cost is that a failed migration or seed step is only visible in the logs.

Because the seeder runs on every start, the seeded accounts (matched by email) get their name, phone, role and password reset to the seeder's values each time the container restarts. Local development does not use Docker; see [Running locally](#running-locally). There is no `docker-compose.yml`.

### Keep-alive workflow

`.github/workflows/keep-alive.yml` is the repository's only workflow. It is not continuous integration: it does not build or test anything. It calls `GET /health` on the live site every 5 minutes between 06:00 and 20:55 UTC (and on demand through `workflow_dispatch`), and fails the run if the request still fails after three retries.

Its purpose is to keep the free Render instance awake during the day and to keep the free Supabase project active, because `/health` also queries the database. The window is deliberately limited: according to the comment in the workflow, the free instance hours (750 per month) are shared by every free service in the Render workspace, and one service kept awake around the clock would use the whole budget.

### Other deployment notes

- `nixpacks.toml` is left over from an earlier Railway deployment. Render builds from the Dockerfile.
- `bootstrap/app.php` calls `trustProxies(at: '*')` so that Laravel generates HTTPS URLs behind Render's proxy.

## Key technical decisions and trade-offs

- **Server-rendered Blade instead of an SPA and API.** The whole workflow is forms and lists, so Blade keeps the code small. The cost is that there is no API to reuse from another client.
- **Role as an enum on `users` plus one middleware.** `role:klijent,serviser,administrator` on route groups is easy to read and audit. It is coarse, and per-record rules (ownership of a request or a vehicle) are written directly in the controllers instead of in policies.
- **Scaffolded with Blueprint, then edited by hand.** `draft.yaml` produced the models, migrations, factories, Form Requests and tests. The controllers were later written with inline validation. The unused Form Requests were removed, and the generated factories and tests (which no longer matched the application) were replaced by hand-written ones.
- **Stock is decremented when a repair is saved, inside a transaction.** The request and each part row are locked (`lockForUpdate`), insufficient stock or a wrong request status aborts the whole save, and a failure leaves no half-written repair. The locking is meaningful on PostgreSQL and MySQL only; the tests run on SQLite, which ignores it.
- **Report processing time is computed in PHP.** The average number of days between creation and completion is calculated from the rows rather than with `DATEDIFF`, which only MySQL/MariaDB provides, so one query works on SQLite, MySQL and PostgreSQL. This is fine for a small table and would be replaced by per-driver SQL for a large one.
- **Boot-time migrate and seed in the container `CMD`, never blocking startup.** This avoids a separate release step on the free plan and avoids a stuck deploy when the database is down, at the price of hiding failures in the logs and resetting seeded accounts on restart.
- **File sessions and cache in production, database-backed locally.** Fewer database round trips on a free tier. Sessions live on the container's disk, so a restart or redeploy logs everyone out, and a form opened before a restart fails with a 419 "page expired" error.
- **Free-tier split hosting with a keep-alive ping.** Compute on Render, database on Supabase, and a scheduled workflow that keeps both active during the day, within the shared free-hour budget.
- **`trustProxies(at: '*')`.** Needed for correct HTTPS URLs behind Render's proxy. It trusts forwarded headers from any source, which is acceptable only because the service is reachable through the platform's router.

## Known limitations

**Missing or not implemented**
- PDF sealing certificates are not implemented. `repairs.pdf_path` is never written or read, and there is no PDF library. The only "PDF" feature is the Print button on the reports page, which opens the browser's print dialog.
- There is no continuous integration. The tests run locally only; the one workflow is the keep-alive ping.
- Docker: the image uses PHP's built-in development server, runs as root, has no health check and no `.dockerignore`, and there is no `docker-compose.yml`. Running the image locally has not been verified.
- Email: password reset and email verification are wired up by Breeze, but no mail transport is configured in production, and verification is not enforced.
- Language: `lang/sr` and `lang/en` exist (128 keys each) and a `/locale/{sr|en}` route stores the choice, but no view links to that route and only 6 of the 44 Blade views use translation helpers. Flash messages are hard-coded in Serbian.

**Behaviour that is still wrong or unchecked**
- The diagnostic and repair forms can be opened for a request in any status; only saving (a diagnostic or a repair) is checked, and a rejected save shows a validation error.
- The "active technicians" figure on the reports page counts technicians with at least one assigned request over all time, not only in the selected date range.
- The reports date range is passed to `whereBetween` as plain dates, so the end date is treated as midnight at the start of that day.
- Deleting a user or part that is still referenced fails at the database level (no cascade rules) and is not handled with a friendly message.
- Environments differ: MariaDB/MySQL locally, PostgreSQL in production, and the tests use SQLite. The report query was verified on SQLite only.

**Housekeeping**
- `draft.yaml` is out of date: it lists the status `u_dijagnostici`, while the migrations use `zavrsena_dijagnostika`. The `u_popravci` status exists in the enum but is never set.
- Breeze's email-verification, password-confirmation and `PUT /password` routes are not linked from any page of the application.
- `nixpacks.toml` belongs to an abandoned Railway deployment.
- The low-stock threshold (quantity of 2 or less) is hard-coded in `DashboardController`.
- The demo accounts have public credentials and are reset on every container start (see [Demo accounts](#demo-accounts)).

## Author

**Vukašin Riznić**
[github.com/vukasinriznic](https://github.com/vukasinriznic)
