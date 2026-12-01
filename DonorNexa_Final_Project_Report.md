# DonorNexa — Final Project Report

**Connecting Donors. Bridging Lives. Saving Hope.**  
*A Smart Emergency Blood-Donor Coordination Portal using Native PHP 8.2 & MySQL/MariaDB*

| Project Metadata | Details |
|---|---|
| **Course** | Web Engineering (Department of Software Engineering) |
| **Assessment Type** | Complex Engineering Problem (CEP) — Semester Project |
| **Platform Name** | DonorNexa |
| **Technology Stack** | Native PHP 8.2+ (PDO, OOP), MySQL/MariaDB (InnoDB), HTML5, CSS3 (25 modular files, 4,120 lines), Vanilla ES6+ JS, Chart.js (local vendor bundle) |
| **Server Environment** | Apache / XAMPP & PHP Built-in Development Server (`127.0.0.1:8080`) |
| **Timezone Standard** | `Asia/Karachi` (`+05:00`) synchronized in PHP and MySQL |
| **Seed Dataset** | 46 Users (1 Admin, 5 Hospitals, 40 Donors), 10 Pakistani Cities, 21 Blood Requests, Donations, Inventory, Audit Logs |

---

## Executive Summary

Emergency blood arrangement across Pakistani hospitals currently depends on informal WhatsApp broadcasts, phone trees, and social media posts. That ad-hoc process loses critical hours, exposes donor phone numbers publicly, repeatedly fatigues the same willing donors, contacts medically ineligible individuals, and frequently leads to double-allocation where multiple donors travel for a single unit while another emergency goes unserved.

**DonorNexa** solves this coordination problem with a layered, framework-free PHP 8.2 and MySQL/MariaDB (InnoDB) web platform. It connects verified hospitals with medically eligible, geographically proximate blood donors in real time while strictly enforcing privacy, anti-misuse rules, and concurrency safety. Every state transition is persisted inside ACID database transactions and recorded in an append-only `audit_logs` trail.

Key verified achievements in the completed build:
- **Zero External PHP/CSS Frameworks:** 22 core PHP files in `src/` (63 PHP files project-wide, 0 syntax lint errors) and 25 hand-written modular CSS files totaling 4,120 lines with Light and Neutral Matte Dark themes.
- **Data-Driven ABO/Rh & Scoring Engine:** Full 8-group compatibility stored relationally in `blood_compatibility` and ranked out of 100 points (`DefaultScoringStrategy`) across exact blood group (+40), same city (+25), rest period (+20), and historical response rate (+15).
- **Concurrency-Safe Unit Allocation:** `RequestService::accept()` executes inside `Database::transaction()` using `SELECT ... FOR UPDATE` row-level locks to prevent over-allocation under simultaneous acceptances.
- **Database-Enforced Integrity:** 13 normalized InnoDB tables with `CHECK`, `ENUM`, `UNIQUE`, and foreign key `ON DELETE` rules, composite search indexes, the `v_eligible_donors` view, and triggers `trg_donation_after_insert` and `trg_requests_critical_limit`.
- **Defense-in-Depth Security:** BCrypt password hashing with constant-time dummy verification, session fixation regeneration + User-Agent fingerprinting, 256-bit CSRF tokens (`hash_equals`), strict CSP headers, output escaping (`e()`), PDO prepared statements, whitelisted pagination sorting, private outside-webroot PDF licence storage (`storage/licences/`), and CSV formula-injection neutralization.

---

## 1. Problem Analysis & System Objectives

### 1.1 Failures of Informal Coordination
| ID | Current Problem | Operational Impact | DonorNexa Solution |
|---|---|---|---|
| **P1** | Manual phone calls and social posts | Hours lost before locating a match | Instant algorithmic scoring & ranked notification on request creation |
| **P2** | Unverified posters and fake requests | Wasted donor trust and hospital effort | Hospitals upload a PDF licence and remain `pending` until Admin verification |
| **P3** | Repeatedly calling the same known donors | Donor fatigue and drop-off | Scoring rewards rest days (`rest_cap = 180`), and 90-day cooldown is enforced by SQL view & trigger |
| **P4** | Contacting medically ineligible people | Wasted screening time during emergencies | `v_eligible_donors` and `EligibilityService` enforce age 18–60, weight >= 50 kg, availability, active status, and cooldown |
| **P5** | Publicly posting personal phone numbers | Privacy loss and harassment | Public board hides patient/donor identities; hospital sees `0300-*******` until acceptance; every reveal is audited |
| **P6** | Simultaneous donors covering one unit | Over-allocation and wasted trips | `SELECT ... FOR UPDATE` row locking inside `Database::transaction()` guarantees exact unit allocation |
| **P7** | No accountability or history | Impossible to detect misuse or spam | Immutable `audit_logs` records actor, action, entity, old/new values, IP, and timestamp |
| **P8** | Heavy pages on slow mobile networks | Fails on low-end devices in emergencies | Lightweight semantic HTML, compressed assets, and targeted `fetch()` JSON endpoints (`api/`) |

### 1.2 Core Design Trade-offs
1. **Speed vs. Verification:** Critical requests widen the broadcast pool nationwide (`multiplier = 3`, `top_n * 3 = 15` donors), but only `verified` hospitals with `trust_score >= 20` can post requests.
2. **Privacy vs. Hospital Need:** Hospitals need direct phone numbers to coordinate donation arrival, so `HospitalController::show()` unmasks numbers *only* for `accepted` or `donated` matches and logs a `contact_revealed` audit entry once per match.
3. **Urgency vs. Fairness:** Urgency widens geographic scope (`city` -> `province` -> `all`), while `DefaultScoringStrategy` and the configurable 90-day cooldown protect recently rested or over-notified donors.

---

## 2. System Architecture & Role Model

DonorNexa implements an Object-Oriented Model-View-Controller (MVC) + Service/Repository architecture with strict separation of concerns and PSR-4-style autoloading (`src/bootstrap.php`).

```mermaid
flowchart TD
    Client["Client Browser (HTML5 / Modular CSS3 / ES6 JS / Chart.js)"]
    Front["public/index.php (Front Controller + Security Headers)"]
    Router["DonorNexa\\Core\\Router + RBAC Guard (config/routes.php)"]
    API["REST JSON Endpoints (api/*.php + DonorNexa\\Core\\Api)"]
    Ctrl["Controllers (Public, Auth, Donor, Hospital, Admin, Notification)"]
    Svc["Domain Services (Matching, Request, Eligibility, Registration, Upload, Report, Expiry)"]
    Repo["Repositories (User, Donor, Hospital, Request, Match, Audit, City, Setting, Notification)"]
    DB[("MySQL/MariaDB InnoDB (13 Tables, v_eligible_donors, 2 Triggers)")]
    Views["Presentation Layer (templates/layout.php + Role Views + Partials)"]

    Client -->|"GET/POST ?r=..."| Front
    Client -->|"AJAX fetch()"| API
    Front --> Router
    Router --> Ctrl
    API --> Svc
    API --> Repo
    Ctrl --> Svc
    Ctrl --> Repo
    Svc --> Repo
    Repo --> DB
    Ctrl --> Views
    Views --> Client
```

### 2.1 System Roles & Route Boundaries
All 41 web routes are centrally declared in `config/routes.php` as `[Controller::class, 'method', [HTTP Verbs], Roles]`:

| Role | Access Boundary | Key Capabilities |
|---|---|---|
| **Guest (`null`)** | Public routes (`home`, `emergencies`, `login`, `register/donor`, `register/hospital`) | View live AJAX vitals (`/api/stats.php`), browse anonymized emergency board with countdowns, register as Donor or Hospital |
| **Donor (`['donor']`)** | `donor/*` + `logout`, `notifications` | Toggle live availability via AJAX (`/api/availability.php`), view eligibility & next eligible date, accept/decline matched requests, view donation history & achievement badges (`1st`, `5th`, `10th donation`), edit profile & photo |
| **Hospital (`['hospital']`)** | `hospital/*` + `logout`, `notifications` | Raise blood requests (if `verified` & `trust_score >= 20`), inspect scored donor table (phones masked until acceptance), notify next donor batch, mark physical donations, manage 8-group blood inventory, close/cancel requests, search eligible donors (`/api/donor_search.php`) |
| **Admin (`['admin']`)** | `admin/*` + `logout`, `notifications` | View Chart.js telemetry (`/api/admin_stats.php`), verify/reject hospitals & stream private PDF licences (`storage/licences/`), block/unblock users, inspect all requests & audit log, manage cities & system settings, export formula-safe CSV reports |
| **System / CLI** | `run_maintenance()` & `cli/expire.php` | Auto-expire overdue `open` requests (`required_by < NOW()`) and mark stale `notified` matches (`> response_hours`) as `no_response` |

### 2.2 Directory Structure & Decoupling
| Directory | Purpose | Key Files |
|---|---|---|
| `config/` | Runtime configuration & route table | `app.php`, `db.php`, `routes.php` |
| `src/Core/` | Framework primitives | `Auth.php`, `Database.php` (`Config`), `ErrorHandler.php` (`Logger`), `Router.php` (`Api`, `Paginator`), `Session.php` (`Csrf`), `Validator.php` |
| `src/Models/` | Domain entity wrappers | `Model.php` (`Model`, `User`, `Donor`, `BloodRequest`) |
| `src/Repositories/` | Prepared-statement PDO data access | `BaseRepository.php`, `UserRepository.php`, `RequestRepository.php` |
| `src/Services/` | Business rules & transactions | `MatchingService.php`, `RequestService.php`, `RegistrationService.php`, `ReportService.php` |
| `src/Controllers/` | HTTP request handlers & CSRF check | `BaseController.php`, `AuthController.php`, `DonorController.php`, `HospitalController.php`, `AdminController.php` |
| `src/Exceptions/` | Typed HTTP status exceptions | `AppException.php` (`401`, `403`, `404`, `409`, `422`, `503`) |
| `public/` | Public web root & static assets | `index.php`, `assets/css/` (25 files), `assets/js/` (`app.js`, `admin.js`, `vendor/chart.umd.js`), `uploads/photos/` |
| `templates/` | Escaped PHP HTML5 views | `layout.php`, `partials/`, `public/`, `auth/`, `donor/`, `hospital/`, `admin/`, `errors/` |
| `api/` | Lightweight JSON endpoints | `stats.php`, `active_requests.php`, `availability.php`, `donor_search.php`, `admin_stats.php` |
| `sql/` | Relational DDL, seed data & analytics | `schema.sql`, `seed.sql`, `queries.sql` |
| `storage/` & `logs/` | Private non-public storage & logs | `storage/licences/*.pdf`, `logs/error.log`, `logs/.last_expiry` |
| `cli/` | Cron maintenance CLI | `expire.php` |

---

## 3. Database Design, 3NF Schema & Relational Features

The database `donornexa` (`utf8mb4_unicode_ci`, InnoDB) consists of **13 tables**, **1 view**, and **2 triggers** defined in `sql/schema.sql`.

### 3.1 Entity-Relationship Diagram (ERD)
```mermaid
erDiagram
    USERS ||--o| DONORS : "has profile"
    USERS ||--o| HOSPITALS : "has profile"
    USERS ||--o{ REMEMBER_TOKENS : "stores"
    USERS ||--o{ NOTIFICATIONS : "receives"
    USERS ||--o{ AUDIT_LOGS : "triggers"
    CITIES ||--o{ DONORS : "locates"
    CITIES ||--o{ HOSPITALS : "locates"
    HOSPITALS ||--o{ BLOOD_REQUESTS : "raises"
    HOSPITALS ||--o{ BLOOD_INVENTORY : "maintains"
    BLOOD_REQUESTS ||--o{ REQUEST_MATCHES : "matches"
    DONORS ||--o{ REQUEST_MATCHES : "receives"
    REQUEST_MATCHES ||--o| DONATIONS : "fulfilled by"
```

### 3.2 Schema Summary, Constraints & Foreign Key Rules
| Table | Primary Key | Key Constraints & Foreign Keys (`ON DELETE`) | Purpose |
|---|---|---|---|
| `cities` | `id` | `UNIQUE uq_city(city_name)` | Pakistani cities & provinces reference |
| `settings` | `setting_key` | — | Live admin-tunable parameters (`cooldown_days=90`, `top_n=5`, `response_hours=12`) |
| `blood_compatibility` | `(donor_group, recipient_group)` | `ENUM` 8 ABO/Rh groups | Data-driven 28-row compatibility matrix (O- universal donor, AB+ universal recipient) |
| `users` | `id` | `UNIQUE uq_users_email(email)`, `ENUM` role/status | Authentication & RBAC identity |
| `donors` | `user_id` | FK `users(id) CASCADE`, FK `cities(id) RESTRICT`, `UNIQUE uq_donors_cnic`, `CHECK weight BETWEEN 30 AND 250`, `CHECK phone REGEXP '^03[0-9]{2}-[0-9]{7}$'` | Donor medical & availability profile |
| `hospitals` | `user_id` | FK `users(id) CASCADE`, FK `cities(id) RESTRICT`, `UNIQUE uq_hospitals_licence`, `CHECK trust_score BETWEEN 0 AND 100` | Hospital registration, verification & trust rating |
| `remember_tokens` | `id` | FK `users(id) CASCADE`, `CHAR(64) token_hash` | Hashed persistent login tokens |
| `blood_requests` | `id` | FK `hospitals(user_id) CASCADE`, `CHECK units_needed BETWEEN 1 AND 10`, `CHECK units_fulfilled <= units_needed` | Emergency blood requests & allocation counter |
| `request_matches` | `id` | FK `blood_requests(id) CASCADE`, FK `donors(user_id) CASCADE`, `UNIQUE uq_match_request_donor(request_id, donor_id)` | Ranked donor notifications & responses |
| `donations` | `id` | `UNIQUE uq_donation_match(match_id)`, FK `request_matches(id) RESTRICT`, FK `users(id) SET NULL`, `CHECK units BETWEEN 1 AND 2` | Verified physical blood donations |
| `blood_inventory` | `(hospital_id, blood_group)` | FK `hospitals(user_id) CASCADE` | Hospital blood bank stock per blood group |
| `notifications` | `id` | FK `users(id) CASCADE` | In-app notification inbox |
| `audit_logs` | `id` | FK `users(id) SET NULL` | Immutable trail (`user_id`, `action`, `entity`, `old_value`, `new_value`, `ip_address`) |

### 3.3 Indexes & Justification
| Table | Index Name & Columns | Justification |
|---|---|---|
| `users` | `idx_users_role_status (role, status)` | Accelerates active user filtering by role in Admin Console and public donor counts |
| `donors` | `idx_donors_group_city (blood_group, city_id)` | Serves `MatchingService::candidates()` and `/api/donor_search.php` filtering on blood group + city |
| `donors` | `idx_donors_available (is_available, last_donation_date)` | Speeds up `v_eligible_donors` evaluation for availability and 90-day cooldown |
| `hospitals` | `idx_hospitals_verification (verification_status)` | Filters pending/verified hospitals in Admin Console and dashboard badges |
| `remember_tokens` | `idx_remember_lookup (user_id, token_hash)` | Direct composite lookup during cookie-based session restoration in `Auth::userIdFromRememberCookie()` |
| `blood_requests` | `idx_requests_status_deadline (status, required_by)` | Optimizes the public Active Emergencies board and `ExpiryService::run()` overdue scan |
| `blood_requests` | `idx_requests_hospital (hospital_id, status)` | Speeds up hospital dashboard pagination and `countOpenCritical()` limit check |
| `blood_requests` | `idx_requests_group (blood_group, status)` | Optimizes demand-by-blood-group analytics and filters |
| `request_matches` | `idx_matches_donor (donor_id, status)` & `idx_matches_status (status, notified_at)` | Serves donor inbox queries, `responseRate()`, and stale-notification expiry scans |
| `notifications` | `idx_notifications_user (user_id, is_read)` | Fast unread notification badge count in navbar (`NotificationRepository::unreadCount()`) |
| `audit_logs` | `idx_audit_created`, `idx_audit_entity`, `idx_audit_user` | Supports reverse-chronological paging, per-entity `contact_revealed` checks, and user filtering |

### 3.4 Normalization (3NF), View, Triggers & Transactions
- **3NF Compliance & Controlled Denormalization:** Non-key attributes depend strictly on their primary keys; derived metrics (donor age, response rate, next eligible date, remaining units) are computed dynamically. Three controlled denormalizations exist with database/transactional invariants: `blood_requests.units_fulfilled` (locked via `FOR UPDATE` + `CHECK`), `donors.last_donation_date` (maintained by trigger), and `hospitals.trust_score` (policy value updated on cancellation).
- **View (`v_eligible_donors`):** Joins `donors`, `users`, and `cities` where `u.status = 'active'`, `d.is_available = 1`, `d.weight >= 50`, `TIMESTAMPDIFF(YEAR, d.dob, CURDATE()) BETWEEN 18 AND 60`, and `DATEDIFF(CURDATE(), d.last_donation_date) >= cooldown_days` (read live from `settings`).
- **Trigger 1 (`trg_donation_after_insert`):** Fires `AFTER INSERT ON donations` to advance `donors.last_donation_date = NEW.donated_on`, initiating the 90-day cooldown automatically at the database layer.
- **Trigger 2 (`trg_requests_critical_limit`):** Fires `BEFORE INSERT ON blood_requests` and raises `SQLSTATE '45000'` if a hospital already has `>= 3` `open` `Critical` requests, backing up the application check in `RequestService::create()`.
- **Transactions (`Database::transaction()`):** PDO transactions wrap `create()`, `accept()`, `decline()`, `markDonated()`, `cancel()`, `close()`, `registerDonor()`, `registerHospital()`, and `ExpiryService::run()` with `ATTR_EMULATE_PREPARES => false` and `PDO::ERRMODE_EXCEPTION`.

---

## 4. Meaningful JOIN & Aggregate SQL Queries (Live Execution Output)

All 8 analytical queries in `sql/queries.sql` were executed directly against the live `donornexa` database:

1. **Q1 — Hospital Fulfilment Performance (`JOIN` + `LEFT JOIN` + `GROUP BY`):**
```sql
SELECT h.hospital_name, c.city_name,
       COUNT(r.id) AS total_requests,
       SUM(r.status IN ('fulfilled','closed')) AS successful,
       ROUND(100 * SUM(r.status IN ('fulfilled','closed')) / COUNT(r.id), 1) AS success_pct,
       h.trust_score
FROM hospitals h
JOIN cities c ON c.id = h.city_id
LEFT JOIN blood_requests r ON r.hospital_id = h.user_id
GROUP BY h.user_id, h.hospital_name, c.city_name, h.trust_score
ORDER BY success_pct DESC;
```
Observed output: Liaquat University Hospital, Hyderabad (`6` requests, `3` successful, `50.0%`, trust `85`); Shaukat Khanum Memorial, Lahore (`5`, `2`, `40.0%`, trust `85`); LUMHS Jamshoro (`5`, `2`, `40.0%`, trust `100`); Civil Hospital Karachi (`5`, `1`, `20.0%`, trust `95`); Sukkur Medical Centre (`0`, `NULL`, `NULL`, trust `100`).

2. **Q2 — Live Eligible Donors by Blood Group & City (View `v_eligible_donors` + `GROUP BY`):**
Returned 20 `(blood_group, city_name)` buckets totaling 24 currently eligible donors (e.g., `A+` Sukkur: `2`, `B+` Lahore: `2`, `AB+` Sukkur: `2`, `O-` Jamshoro: `2`).

3. **Q3 — Unmet Demand vs. Same-Group Supply (`GROUP BY` + Correlated Subquery + `HAVING`):**
Identifies blood groups where open `units_needed - units_fulfilled` exceeds eligible donors of that group.

4. **Q4 — Donor Leaderboard (4-Table `JOIN` + `COUNT`/`MAX`/`ROUND`):**
Returned 9 donors with completed donations (led by Faisal Shaikh `O+` Larkana: `2` donations, Imran Ansari `O-` Lahore: `2`, Hamza Siddiqui `A+` Jamshoro: `2` with `67%` response rate).

5. **Q5 — Donor Fatigue / Non-Response Check (Derived Subquery + `JOIN`):**
Identified 6 donors notified `>= 3` times with `0` acceptances (e.g., Bilal Qureshi `O-`: `8` notifications, Hussain Ansari `O-`: `7`, Saad Khan `O-`: `4`).

6. **Q6 — Weekly Request Volume & Critical Trend (Time-Series `GROUP BY`):**
Grouped requests over the past 8 weeks (`2026-10-12`: `2`, `2026-10-19`: `4` [`1` Critical], `2026-10-26`: `1`, `2026-11-02`: `9` [`3` Critical], `2026-11-23`: `1`).

7. **Q7 — Relational Compatibility Lookup (`blood_compatibility`):**
Querying `recipient_group = 'AB-'` returned `['A-', 'B-', 'AB-', 'O-']`.

8. **Q8 — Entity Audit Trail (`LEFT JOIN users`):**
Inspecting `entity = 'blood_requests:16'` returned the chronological `system` expiry transition (`open -> expired` at `2026-11-01 10:53:13`).

---

## 5. Core Domain Engine & Algorithms

### 5.1 Multi-Criteria Donor Scoring (`DefaultScoringStrategy`)
In `src/Services/MatchingService.php`, `MatchingService::notifyBatch()` pulls eligible, compatible donors not already matched to the request and not currently holding an active `accepted` commitment, then scores each candidate out of **100 points** using `config/app.php` weights:

$$\text{Score} = S_{\text{group}} + S_{\text{geo}} + S_{\text{rest}} + S_{\text{resp}}$$

- **$S_{\text{group}}$ (`+40`):** Awarded when `donor['blood_group'] === request['blood_group']` (otherwise `0`, though the donor is still ABO/Rh compatible).
- **$S_{\text{geo}}$ (`+25`):** Awarded when `donor['city_id'] === request['city_id']`.
- **$S_{\text{rest}}$ (up to `+20`):** Scaled linearly as $20 \times \frac{\min(\text{days\_since\_donation},\ 180)}{180}$.
- **$S_{\text{resp}}$ (up to `+15`):** Scaled by `MatchRepository::responseRate()` (`accepted + donated` over total answered/expired notifications, defaulting to `0.5` when no prior history exists).

### 5.2 Urgency-Tiered Broadcast Pool
`MatchingService::notifyBatch()` multiplies admin-configurable `settings.top_n` (default `5`) by the urgency tier in `config/app.php`:
- **Normal:** `scope = 'city'`, `multiplier = 1` (Top 5 eligible donors in the hospital's city).
- **Urgent:** `scope = 'province'`, `multiplier = 2` (Top 10 eligible donors across the province).
- **Critical:** `scope = 'all'`, `multiplier = 3` (Top 15 eligible donors nationwide).

### 5.3 Anti-Race-Condition Allocation (`RequestService::accept()`)
```mermaid
sequenceDiagram
    participant D1 as Donor A
    participant D2 as Donor B
    participant Svc as RequestService::accept()
    participant DB as InnoDB (blood_requests row)

    D1->>Svc: POST accept (match_id=1)
    D2->>Svc: POST accept (match_id=2)
    Svc->>DB: BEGIN TRANSACTION + SELECT ... FOR UPDATE (Donor A acquires row lock)
    Svc->>DB: Donor B blocks waiting on row lock
    Svc->>DB: Check status='open', deadline > NOW(), units_fulfilled < units_needed
    Svc->>DB: UPDATE match='accepted', units_fulfilled = units_fulfilled + 1, INSERT audit_logs
    Svc->>DB: COMMIT (Releases lock)
    DB-->>Svc: Donor B acquires lock, sees units_fulfilled == units_needed
    Svc-->>D2: ROLLBACK + ConflictException (HTTP 409)
```

### 5.4 Lifecycle Automation & Anti-Misuse
- **Auto-Expiry (`ExpiryService::run()`):** Invoked lazily (throttled to once every 60 seconds via `logs/.last_expiry` in `run_maintenance()`) and via `php cli/expire.php` for OS cron/Task Scheduler. Transitions overdue `open` requests to `expired` and unanswered matches older than `settings.response_hours` (12h) to `no_response`.
- **Anti-Misuse:** `RequestService::create()` locks the hospital row (`FOR UPDATE`) and enforces `max_open_critical = 3`, `min_trust_to_post = 20`, and `cancel_penalty = 5` (cancelling an open/fulfilled request deducts 5 points from `hospitals.trust_score`).

---

## 6. Mandatory Concept Coverage Matrix (PHP + Full Stack)

| Concept | Implementation in DonorNexa | Exact File(s) & Class(es) |
|---|---|---|
| **Variables, data types, arrays, functions, loops, conditionals** | Compatibility map, scoring weights, badge calculation, helper formatters | `src/helpers.php`, `src/Services/MatchingService.php` (`CompatibilityService`, `DefaultScoringStrategy`), `src/Controllers/DonorController.php` (`badges()`) |
| **OOP: classes, interfaces, inheritance, traits, namespaces, autoloading** | `ScoringStrategy` interface implemented by `DefaultScoringStrategy`; `Model` inherited by `User`, `Donor`, `BloodRequest`; `BaseController` inherited by 5 controllers; `BaseRepository` inherited by repos; `Auditable` trait; `DonorNexa\*` autoloader | `src/bootstrap.php`, `src/Services/MatchingService.php`, `src/Models/Model.php`, `src/Controllers/BaseController.php`, `src/Repositories/BaseRepository.php`, `src/Core/Database.php` (`Auditable`) |
| **Forms & superglobals (`$_GET`, `$_POST`, `$_FILES`, `$_SERVER`)** | Registration forms, photo/PDF uploads, request creation, search/sort/pagination filters, CSRF header/IP lookup | `src/Controllers/BaseController.php` (`input()`, `filters()`, `page()`), `src/Controllers/AuthController.php`, `src/Controllers/DonorController.php`, `src/Services/RegistrationService.php` |
| **Sessions & cookies** | Strict session mode, idle timeout (`1800s`), UA fingerprint, flash messages, old input preservation, `dn_remember` SHA-256 cookie (`HttpOnly`, `SameSite=Lax`, conditional `Secure`) | `src/Core/Session.php` (`Session`), `src/Core/Auth.php` (`Auth::attempt()`, `issueRememberCookie()`) |
| **`include`/`require` & templating** | Front controller, shared bootstrap, master `layout.php` with `ob_start()`/`ob_get_clean()`, reusable partials (`navbar`, `footer`, `flash`, `emergency_card`, `pagination`, `notifications`, `modal`) | `public/index.php`, `src/bootstrap.php`, `src/Controllers/BaseController.php` (`render()`), `templates/layout.php`, `templates/partials/*.php` |
| **File handling & uploads** | Profile photo validation/GD resize (`600px` max), private PDF licence upload (`storage/licences/`), admin inline PDF streaming, CSV export streaming, `logs/error.log` & `.last_expiry` | `src/Services/RegistrationService.php` (`UploadService`), `src/Controllers/AdminController.php` (`licence()`), `src/Services/ReportService.php` (`exportCsv()`), `src/Core/ErrorHandler.php` (`Logger`) |
| **Date & time functions** | `Asia/Karachi` PHP & MySQL session timezone, age check (`18–60`), 90-day cooldown calculation, request deadline bounds (`+10 minutes` to `+30 days`), JS live countdown timers | `config/app.php`, `src/Core/Database.php`, `src/Models/Model.php` (`Donor::age()`, `eligibleOn()`), `src/Services/RequestService.php`, `public/assets/js/app.js` |
| **Regular expressions & `filter_var`** | `CNIC` (`/^\d{5}-\d{7}-\d$/`), `MOBILE` (`/^03\d{2}-\d{7}$/`), `NAME`, `PASSWORD`, `FILTER_VALIDATE_EMAIL`, `FILTER_VALIDATE_INT`, `FILTER_VALIDATE_BOOLEAN`, filename regex sanitization | `src/Core/Validator.php` (`Validator`), `api/availability.php`, `api/donor_search.php`, `src/Services/RegistrationService.php` (`UploadService::deletePhoto()`), `src/Controllers/AdminController.php` (`licence()`) |
| **Error & exception handling** | Typed exception hierarchy (`AppException`, `ConflictException`, `DatabaseException`, `ForbiddenException`, `NotFoundException`, `UnauthorizedException`, `ValidationException`), global exception handler, friendly `401/403/404/500` views, JSON errors for `/api/` | `src/Exceptions/AppException.php`, `src/Core/ErrorHandler.php` (`ErrorHandler`) |
| **MySQL with PDO, prepared statements, transactions** | Singleton PDO (`EMULATE_PREPARES => false`), `Database::transaction()` wrapper, `SELECT ... FOR UPDATE` row locking | `src/Core/Database.php` (`Database`), `src/Repositories/*.php`, `src/Services/RequestService.php` |
| **Joins, aggregates, `GROUP BY`, subqueries, views** | Public stats, weekly request bar chart, demand vs. supply derived-table `LEFT JOIN`, `v_eligible_donors`, 8 report queries | `src/Services/ReportService.php`, `sql/schema.sql`, `sql/queries.sql` |
| **HTML5 semantic markup & forms** | `<header>`, `<nav>`, `<main>`, `<section>`, `<article>`, `<footer>`, skip link, `<label>`, ARIA `aria-live`/`aria-expanded`/`aria-sort`, `<caption class="sr-only">` | `templates/layout.php`, `templates/partials/navbar.php`, `templates/donor/*.php`, `templates/hospital/*.php`, `templates/admin/*.php` |
| **CSS3: Flexbox/Grid, media queries, variables** | 25 hand-written stylesheets (4,120 lines), CSS custom properties for Light & `[data-theme="dark"]` Neutral Matte Dark themes, responsive breakpoints & reduced-motion/print rules | `public/assets/css/00-variables.css` through `24-polish.css` (see `public/assets/css/README.md`) |
| **JavaScript: DOM, events, Fetch/AJAX, validation** | Debounced donor live search, async stats & emergency board refresh, availability toggle with `X-CSRF-Token`, countdown timers, client-side validation matching PHP rules, Chart.js admin telemetry | `public/assets/js/app.js`, `public/assets/js/admin.js`, `public/assets/js/vendor/chart.umd.js` |
| **Security: `password_hash`, CSRF token, `htmlspecialchars`, prepared statements** | BCrypt hashing, timing-safe login, 256-bit CSRF token (`hash_equals`), `e()` escaping, RBAC `Router`, security headers & CSP | `src/Core/Auth.php`, `src/Core/Session.php` (`Csrf`), `src/helpers.php` (`e()`), `src/Core/Router.php`, `public/index.php` |
| **Pagination, sorting & search** | `Paginator::paginate()` with whitelisted `$sortMap` keys, dynamic `WHERE` binding, URL state preservation via `list_url()` & `sort_link()` | `src/Core/Router.php` (`Paginator`), `src/helpers.php`, `src/Repositories/UserRepository.php`, `src/Repositories/RequestRepository.php`, `templates/partials/pagination.php` |

---

## 7. Security Hardening & OWASP Top-10 Measures

| Threat / Category | Implemented Control | Verification / File |
|---|---|---|
| **SQL Injection (A03)** | `PDO::ATTR_EMULATE_PREPARES => false` + 100% bound parameters; `Paginator` validates sort column against explicit `$sortMap` whitelist and forces `ASC`/`DESC`. | `src/Core/Database.php`, `src/Core/Router.php` |
| **Cross-Site Scripting (A03)** | `e()` wraps `htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`; JS builds nodes with `textContent` instead of `innerHTML`; CSP restricts `default-src 'self'`, `frame-ancestors 'none'`. | `src/helpers.php`, `public/assets/js/app.js`, `public/index.php` |
| **CSRF (A01/A05)** | `Csrf::token()` generates 64-hex random token (`random_bytes(32)`), verified via `hash_equals()` in `BaseController::__construct()` (POST forms) and `Api::requirePost()` (`X-CSRF-Token`). | `src/Core/Session.php`, `src/Controllers/BaseController.php`, `src/Core/Router.php` |
| **Broken Access Control / IDOR (A01)** | `Router::dispatch()` checks session role before controller invocation; `HospitalController::ownRequest()` and `RequestService::accept()`/`decline()` verify ownership by `user()->id`. | `src/Core/Router.php`, `src/Controllers/HospitalController.php`, `src/Services/RequestService.php` |
| **Authentication & Session Hijacking (A07)** | `password_hash(..., PASSWORD_DEFAULT)`, dummy `password_verify()` on unknown emails, 5-attempt / 60s brute-force lock, `session_regenerate_id(true)` on login, SHA-256 `dn_remember` tokens, `HttpOnly` + `SameSite=Lax`, UA fingerprint & 1800s idle timeout. | `src/Core/Auth.php`, `src/Core/Session.php` |
| **Insecure File Uploads (A04)** | `finfo(FILEINFO_MIME_TYPE)` magic-byte inspection + `getimagesize()` check + GD re-encoding (`600px`) + 32-hex random filename; PDF licences stored outside `public/` in `storage/licences/` and streamed with `X-Content-Type-Options: nosniff`. | `src/Services/RegistrationService.php`, `src/Controllers/AdminController.php` |
| **CSV Formula Injection** | `ReportService::csvSafe()` prefixes cells starting with `=`, `+`, `-`, `@` with `'` and emits UTF-8 BOM. | `src/Services/ReportService.php` |
| **HTTP Security Headers** | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `X-XSS-Protection: 1; mode=block`, `Referrer-Policy: same-origin`, `Permissions-Policy`, `header_remove('X-Powered-By')`. | `public/index.php` |

---

## 8. Verification & Test-Case Results

All checks below were executed on the running local environment (`PHP 8.2.12`, `mysqld` on `127.0.0.1:3306`, server at `http://127.0.0.1:8080`) on `2026-12-01`:

| Test ID | Test Case | Expected Result | Observed Result | Status |
|---|---|---|---|---|
| **TC-01** | PHP syntax lint across entire codebase (`php -l` on all 63 `.php` files) | 0 syntax/parse errors | `63` files checked, `0` failures | **PASS** |
| **TC-02** | Root gateway & public home page (`GET /` and `GET /public/index.php?r=home`) | `/` redirects (302) to `public/index.php`; `r=home` returns 200 HTML | `GET /` -> `302 Location: public/index.php`; `r=home` -> `200` (`14,597` bytes) | **PASS** |
| **TC-03** | Public emergency board & login page (`r=emergencies`, `r=login`) | HTTP 200 rendered views without private data | `r=emergencies` -> `200` (`11,864` bytes); `r=login` -> `200` (`11,185` bytes) | **PASS** |
| **TC-04** | Public JSON endpoints (`GET /api/stats.php`, `/api/active_requests.php`) | HTTP 200 valid JSON | `stats.php` -> `200` `{"active_requests":0,"registered_donors":39,"units_fulfilled":12}`; `active_requests.php` -> `200` `{"requests":[]}` | **PASS** |
| **TC-05** | Unauthenticated RBAC protection (`r=donor/dashboard`, `r=admin/dashboard`, `/api/admin_stats.php`, `/api/donor_search.php`) | Web routes redirect (`302`) to `r=login`; API routes return `401 JSON` | Web routes -> `302 /public/index.php?r=login`; API routes -> `401 {"error":"Login required."}` | **PASS** |
| **TC-06** | Admin login, security headers & telemetry API (`admin@donornexa.pk`) | Redirect to `r=admin/dashboard`, CSP/XFO/XCTO headers set, `/api/admin_stats.php` returns JSON summary | `200` at `r=admin/dashboard`; `CSP: True`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`; JSON summary returned (`users: 45`, `eligible_donors: 24`, `fulfilment_rate: 38%`) | **PASS** |
| **TC-07** | Cross-role authorization boundary (Admin requesting `r=donor/dashboard`) | HTTP 403 Forbidden | Returned HTTP `403` | **PASS** |
| **TC-08** | CSRF protection negative test (`POST r=login/submit` with invalid `_csrf`) | HTTP 403 Forbidden | Returned HTTP `403` | **PASS** |
| **TC-09** | Blocked account login enforcement (`donor40@example.com`) | Login rejected with blocked-account notice | Returned to `r=login` (`200`) with blocked account error message | **PASS** |
| **TC-10** | Unknown route handling (`r=nonexistent`) | HTTP 404 friendly error template | Returned HTTP `404` (`7,758` bytes) | **PASS** |
| **TC-11** | SQL analytics & schema integrity (`mysql donornexa < sql/queries.sql`) | All 8 queries execute cleanly on InnoDB schema/view/triggers | All 8 queries exited `0` and returned valid result sets | **PASS** |
| **TC-12** | CLI auto-expiry runner (`php cli/expire.php`) | Runs cleanly and logs counts | Exited `0`: `[2026-12-01 18:49:47] expired requests: 0, no-response matches: 0` | **PASS** |

---

## 9. Limitations & Future Work

1. **In-App Notifications Only:** Notifications are persisted in the `notifications` table rather than dispatched via SMS, WhatsApp, or Web Push. Future work can integrate a Pakistan SMS gateway or Firebase Cloud Messaging inside `MatchingService::notifyBatch()`.
2. **Manual Hospital Inventory:** `blood_inventory` is incremented on `markDonated()` or updated manually by hospital coordinators rather than synced with an external Laboratory/Hospital Information System (HL7/FHIR).
3. **Lazy Maintenance vs. Scheduled Cron:** By default, `run_maintenance()` triggers `ExpiryService` during web traffic (throttled every 60s). Production deployments should schedule `php cli/expire.php` via Windows Task Scheduler or Linux cron.
4. **Single-Role Accounts:** `users.role` enforces one role per email address; an individual who is both a donor and a hospital coordinator must maintain two separate accounts.
5. **Time-Sensitive Seed Deadlines:** Because `seed.sql` calculates request `required_by` deadlines relative to import time (`NOW() + INTERVAL ...`), an older imported database snapshot running on a later date (such as `2026-12-01`) will naturally have its earlier `open` requests transitioned to `expired` by `ExpiryService` (`active_requests: 0` until new requests are created or `seed.sql` is re-imported). Hospitals can immediately create new requests from the Hospital Console for live demos.
6. **Optional Urdu Localization:** Currently implemented in English (`en`) with semantic labels; adding an Urdu (`ur`, RTL) translation layer is a natural accessibility enhancement.

---

## 10. Setup & Evaluation Credentials

### Quick Localhost Setup
1. Import database schema and seed data into MySQL/MariaDB:
   ```bash
   mysql -u root < sql/schema.sql
   mysql -u root < sql/seed.sql
   ```
2. Verify `config/db.php` (`127.0.0.1:3306`, DB `donornexa`, user `root`, empty password by default, overridable via `DN_DB_*` environment variables).
3. Serve via XAMPP (`http://localhost/DonorNexa/public/`) or PHP's built-in server from the project root:
   ```bash
   php -S 127.0.0.1:8080 -t .
   ```
   Then open **http://127.0.0.1:8080** in a browser.

### Pre-Seeded Test Accounts
| Role | Email | Password | Context |
|---|---|---|---|
| **Administrator** | `admin@donornexa.pk` | `Admin@123` | Full governance, hospital licence review, audit logs, CSV export |
| **Hospital (Verified)** | `hospital.luh@donornexa.pk` | `Hospital@123` | Liaquat University Hospital, Hyderabad (Trust: 85/100) |
| **Hospital (Verified)** | `hospital.civil@donornexa.pk` | `Hospital@123` | Civil Hospital Karachi |
| **Hospital (Verified)** | `hospital.lumhs@donornexa.pk` | `Hospital@123` | LUMHS Jamshoro |
| **Hospital (Verified)** | `hospital.skm@donornexa.pk` | `Hospital@123` | Shaukat Khanum Memorial, Lahore |
| **Hospital (Pending)** | `hospital.sukkur@donornexa.pk` | `Hospital@123` | Sukkur Medical Centre (for admin verification demo) |
| **Donors (Active)** | `donor1@example.com` – `donor39@example.com` | `Donor@123` | Diverse ABO/Rh groups across 10 Pakistani cities |
| **Donor (Blocked)** | `donor40@example.com` | `Donor@123` | Blocked account for authorization testing |
