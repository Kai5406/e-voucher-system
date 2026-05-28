# Implementation Plan — SAPP II E-Voucher System

> Companion to [Work-Plan-E-Voucher-System-SAPP-II.md](Work-Plan-E-Voucher-System-SAPP-II.md).
> That document is the *programme* work plan (the "what" and "why"). This is the *engineering*
> plan (the "how"): locked stack decisions, architecture, database schema, API surface, UI design,
> and a milestone sequence we execute one increment at a time.

---

## 1. Locked Decisions

| Area | Decision | Notes |
|---|---|---|
| Backend | **Laravel 13, API-only** | REST under `/api/v1`. No Filament — this is a headless API. |
| Auth | **Laravel Sanctum** (token-based) | Bearer tokens for the SPA, dealer devices, and USSD/SMS service calls. |
| RBAC | **spatie/laravel-permission** | Roles + granular permissions; Policies gate every resource. |
| Database | **PostgreSQL** | JSONB, PostGIS-ready for GPS tagging, strong for reporting/fraud analytics. |
| Frontend | **React + Vite + TS + MUI** (custom theme) **+ Tailwind utilities** | Migrate `.jsx → .tsx`; MUI theme = the brand/feel, Tailwind layered for layout/spacing. |
| Async / queues | **Redis + Laravel Queue** | SMS dispatch, fraud scans, report exports run off the request path. |
| Integration | **USSD/SMS gateway behind a driver abstraction** | Swap the Malawi provider without touching domain code. |
| Biometrics | **Deferred, non-blocking** | Schema + API carry nullable `thumb_ref` from day one; capture lands when devices arrive. |

### Frontend UI library — rationale
MUI is kept because this is a **data-dense internal admin tool**, not a custom-design product. MUI's
DataGrid, X-Charts, and react-hook-form integration are batteries-included and the existing 8 pages
are already MUI. shadcn was considered and declined: it ships no grid/charts, so every list would be
hand-assembled (TanStack Table + Recharts) — too much rebuild on a phased timeline. **Mantine** is the
only alternative worth revisiting if a lighter feel is wanted later.

---

## 2. Target Architecture

```
                         ┌─────────────────────────────┐
   Admin / Officer ─────▶│  React + Vite + TS (MUI)    │
   (web browser)         │  app.frontend               │
                         └──────────────┬──────────────┘
                                        │ HTTPS  (Bearer JWT)
                                        ▼
   Agro-dealer ─────────▶┌─────────────────────────────┐      ┌──────────────┐
   (web portal)          │  Laravel 13 API  (/api/v1)  │◀────▶│  PostgreSQL  │
                         │  app.backend                 │      └──────────────┘
   USSD/SMS gateway ────▶│  Sanctum · spatie · Policies │      ┌──────────────┐
   (webhooks)            │  Services · Queues           │◀────▶│  Redis queue │
                         └──────────────┬──────────────┘      └──────────────┘
                                        │ driver
                                        ▼
                         ┌─────────────────────────────┐
                         │  SMS/USSD provider (Malawi)  │
                         │  + future biometric SDK      │
                         └─────────────────────────────┘
```

- The web SPA and the dealer portal are the **same React app**, role-gated (already the pattern in
  [app.frontend/src/routes/AppRoutes.jsx](app.frontend/src/routes/AppRoutes.jsx)).
- USSD is the **connectivity fallback** the programme calls critical — it must reach the same domain
  services the web uses, not a parallel code path.

---

## 3. Repository Structure (monorepo)

```
e-voucher-system/
├── app.backend/        ← Laravel 13 API (NEW)
│   ├── app/
│   │   ├── Models/
│   │   ├── Http/Controllers/Api/V1/
│   │   ├── Http/Resources/         ← API response shaping
│   │   ├── Http/Requests/          ← validation
│   │   ├── Policies/
│   │   ├── Services/               ← Voucher, Redemption, Fraud, Sms, Ussd
│   │   └── Enums/                  ← VoucherStatus, Role, AllocationStatus, …
│   ├── database/migrations|seeders|factories/
│   └── routes/api.php
├── app.frontend/       ← React + Vite + TS (MIGRATE existing .jsx → .tsx)
│   └── src/
│       ├── api/        ← typed client, replaces the current mock in services/api.js
│       ├── features/   ← groups, farmers, vouchers, redemption, reports, fraud, users
│       ├── components/ ← layout + shared UI
│       └── types/      ← shared domain types
├── docker-compose.yml  ← postgres + redis + mailpit for local dev
└── readme/             ← this plan + work plan
```

---

## 4. Roles & Access Matrix

| Capability | Admin | Reg. Officer | Agro-dealer | M&E (read) |
|---|:--:|:--:|:--:|:--:|
| User management | ✅ | | | |
| Group register / manage | ✅ | ✅ | | 👁 |
| Farmer register / validate / deregister | ✅ | ✅ | | 👁 |
| Package definitions | ✅ | | | 👁 |
| Voucher generate / allocate | ✅ | | | 👁 |
| Agro-dealer accreditation | ✅ | | | 👁 |
| Redemption (validate & issue) | | | ✅ | |
| Dashboard / reports | ✅ | ✅ | own txns | ✅ |
| Fraud alerts review | ✅ | 👁 | | 👁 |

(👁 = read-only. M&E is a new read-only role implied by the programme's Monitoring & Evaluation phase.)
Current routes already gate `admin` / `officer` / `dealer`; we add `mne` and migrate from the demo
auth in [app.frontend/src/context/AuthContext.jsx](app.frontend/src/context/AuthContext.jsx) to real JWT.

---

## 5. Database Schema (core tables)

PostgreSQL. `id` = bigint identity unless noted. GPS stored as `lat`/`lng` numeric (PostGIS optional later).
All operational tables carry `created_at`/`updated_at`; mutations write to `audit_logs`.

**Identity & access**
- `users` — id, name, email/username (unique), phone, password, role, is_active, last_login_at
- `roles`, `permissions`, pivots — via spatie/laravel-permission

**Geography (seeded reference)** — mirrors Malawi extension structure
- `districts` — id, name (Lilongwe, Dowa, Balaka, Mzimba …)
- `epas` — id, district_id, name (Extension Planning Area)
- `sections` — id, epa_id, name

**Groups**
- `groups` — id, **group_code** (unique, generated), name, type (CLUB|COOP), district_id, epa_id,
  section_id, leader_name, leader_national_id, leader_phone, leader_thumb_ref *(nullable)*,
  gps_lat, gps_lng, status (ACTIVE|SUSPENDED), max_members (default 25, configurable),
  registered_by (user), created_at

**Beneficiaries**
- `farmers` — id, **farmer_code** (unique, generated), group_id, full_name, national_id (unique),
  phone, gender, dob/age, household_size, farm_size_ha, disability_status, thumb_ref *(nullable)*,
  gps_lat, gps_lng, validation_status (PENDING|VALIDATED|REJECTED|DEREGISTERED),
  validation_note, validated_by, registered_by, created_at
  - *Dedup rule:* `national_id` unique; registration does a pre-check (the current mock already does
    this in [app.frontend/src/services/api.js](app.frontend/src/services/api.js)).

**Packages & vouchers**
- `seasons` — id, name, year, is_active (scopes packages + vouchers to a cycle)
- `packages` — id, season_id, name, type (FERTILIZER|SEEDS|COMBO), is_active
- `package_items` — id, package_id, input_name, unit, quantity
- `vouchers` — id, **voucher_code** (unique), qr_payload, season_id, package_id, package_type,
  farmer_id, group_id, status (GENERATED|ISSUED|REDEEMED|CANCELLED|EXPIRED), issued_at,
  redeemed_at, expires_at, allocated_by
  - *Allocation status* (FULL/PARTIAL/NONE) is **derived per farmer** from issued package types —
    logic already prototyped in the mock; it becomes a query/accessor server-side.

**Redemption**
- `agro_dealers` — id, **shop_code** (unique), shop_name, owner_name, district_id, epa_id,
  section_id, gps_lat, gps_lng, device_type (SMARTPHONE|USSD), accreditation_status
  (PENDING|ACCREDITED|REVOKED), user_id (login), created_at
- `redemptions` — id, voucher_id, agro_dealer_id, redeemed_by (user), channel (WEB|USSD|APP),
  gps_lat, gps_lng, status, redeemed_at, confirmation_sms_status
- `redemption_items` — id, redemption_id, package_item_id, quantity_issued *(supports partial issue)*

**Cross-cutting**
- `fraud_alerts` — id, type, severity, subject_type, subject_id, description,
  status (OPEN|REVIEWING|RESOLVED|DISMISSED), detected_at, resolved_by
- `audit_logs` — id, user_id, action, entity_type, entity_id, before (jsonb), after (jsonb), ip
- `notifications` — id, channel (SMS), to, body, status, provider_ref, related_type, related_id, sent_at
- `ussd_sessions` — id, msisdn, session_id, state, last_input, expires_at

---

## 6. API Surface (high level, `/api/v1`)

```
POST   /auth/login                     POST /auth/logout      GET /auth/me
CRUD   /users
GET    /geo/districts|epas|sections    (reference, seeded)
CRUD   /groups            GET /groups?district=&epa=&q=
CRUD   /farmers           GET /farmers?groupId=    GET /farmers/search?nationalId=  (dedup)
POST   /farmers/{id}/validate          POST /farmers/{id}/deregister
CRUD   /packages          CRUD /seasons
POST   /vouchers/generate              POST /vouchers/allocate    POST /vouchers/assign
GET    /vouchers?status=&groupId=
CRUD   /agro-dealers      POST /agro-dealers/{id}/accredit
POST   /redemptions/validate           POST /redemptions          (issue + record)
GET    /stats                          GET /reports/summary       GET /reports/export
GET    /fraud-alerts      POST /fraud-alerts/{id}/resolve
POST   /ussd/callback     POST /sms/callback                       (gateway webhooks)
```

The endpoint *names already expected by the frontend mock* (`/groups`, `/farmers`,
`/vouchers/generate|allocate|assign`, `/stats`, `/reports/summary`) are preserved so the SPA flips
from mock to live by setting `VITE_USE_MOCK=false` — minimal churn.

---

## 7. Frontend UI Design

**Shell:** persistent left **Sidebar** (role-filtered nav), top **Navbar** (user menu, active-season
selector, notification bell), content area — the existing `AppLayout` pattern, themed.

**Theme:** Ministry of Agriculture / SAPP II identity — agriculture-green primary, high-contrast,
large touch targets (officers/dealers may use tablets in the field). Light mode first.

**Page scaffold (consistent across modules):** Page header + action button → filter bar →
DataGrid → create/edit in a side **Drawer** or **Dialog** (react-hook-form + zod resolver).

**Pages by role**
- **Admin:** Dashboard · Users · Groups · Farmers · Packages & Seasons · Voucher Allocation ·
  Agro-dealers · Reports · Fraud Alerts · Settings
- **Officer:** Dashboard · Group Register/Manage · Farmer Register/Validate · Reports
- **Dealer:** Redemption portal (code lookup → eligibility → issue) · My Transactions
- **M&E:** Dashboard · Reports (read-only)

**Field UX for the controls the programme flags as critical**
- GPS capture buttons on group/farmer/dealer/redemption forms (browser geolocation; manual override).
- National ID dedup check fires on blur during farmer registration.
- Biometric: a disabled "Capture Thumb" affordance with a "device pending" tooltip — visible but
  non-blocking, so the flow is built and ready when hardware lands.

---

## 8. Cross-Cutting Concerns

- **Auth & sessions:** Sanctum tokens; SPA stores token (current `evoucher_auth` key), refresh on
  expiry, logout revokes.
- **Audit logging:** every create/update/delete on operational tables → `audit_logs` (the programme
  requires "real-time transaction logs").
- **SMS confirmations:** redemption + allocation events queue an SMS to the beneficiary **and** a
  central-office number (Redemption Flow step 6).
- **Fraud signals:** duplicate national ID, multiple redemptions of one voucher, out-of-area
  redemption (GPS vs dealer/farmer district), redemption velocity, ghost beneficiaries.
- **USSD/SMS abstraction:** `SmsGateway` / `UssdGateway` interfaces with a provider driver; sandbox
  driver for dev. USSD session state in `ussd_sessions`.
- **Offline/low-connectivity:** USSD path is first-class; web redemption tolerates retries.
- **Localization:** copy externalized for English + Chichewa later (not a blocker).

---

## 9. Milestones (execute one at a time)

Each milestone is a shippable increment with an acceptance check. Original work-plan phases are
mapped in the right column.

| # | Milestone | Goal / Acceptance | Maps to |
|---|---|---|---|
| **M0** | **Foundations & scaffolding** | Laravel 13 API + PostgreSQL + Redis + docker-compose up; frontend migrated to TS with themed shell; **real login replaces demo auth**; geography seeded. *Accept:* log in against the real API, land on an empty authenticated dashboard. | Phase 1, 3 |
| **M1** | **Identity, Users & RBAC** | User CRUD, roles/permissions, Policies, token lifecycle, audit-log foundation. *Accept:* admin manages users; non-permitted calls are 403. | Module 1 |
| **M2** | **Geography + Groups** | Group CRUD, code generation, district/EPA/section, GPS, 25-member rule, search. *Accept:* Group Register + Manage pages run on live API. | Phase 2; Module 2 |
| **M3** | **Beneficiaries + dedup + validation** | Farmer CRUD under group, national-ID dedup, validation/deregistration workflow, GPS, nullable biometric field. *Accept:* dedup blocks doubles; validate/deregister works. | Phase 2; Module 3 |
| **M4** | **Packages & Voucher engine** | Seasons, packages + items, voucher generate/allocate/assign, lifecycle states, derived FULL/PARTIAL/NONE, duplicate-package guard. *Accept:* Voucher Allocation page live; allocation report correct. | Phase 4; Module 4 |
| **M5** | **Agro-dealers + Redemption (web)** | Dealer registration/accreditation, redemption validate→eligibility→issue→record, partial issue, SMS stub. *Accept:* end-to-end redemption on the web portal. | Phase 5; Module 5 |
| **M6** | **USSD/SMS integration** | Gateway driver, queued SMS confirmations (beneficiary + central office), USSD redemption + voucher-status flows, webhooks. *Accept:* redemption + confirmation work over USSD/SMS in sandbox. | Phase 5; Key Controls |
| **M7** | **Dashboard, Reporting & M&E** | Live dashboards (registered, issued vs redeemed, redemption rate, by district/EPA), report exports (CSV/PDF/Excel), M&E read role. *Accept:* Dashboard + Reports on real data. | Module 6,7; Phase 8 |
| **M8** | **Fraud alerts & controls** | Fraud rule engine, alert review workflow, transaction-log surfacing, deregistration deterrent. *Accept:* seeded fraud scenarios raise reviewable alerts. | Module 8; Phase 8 |
| **M9** | **Biometric fingerprint** *(pinned)* | Capture/match at registration + redemption via SDK abstraction. *Starts when devices arrive* — schema/API hooks from M3/M5 mean it's additive, never a blocker. | Key Controls |
| **M10** | **Hardening, Pilot & Deployment** | Security review, load test, e2e/UAT, pilot in selected districts, e-Gov data-center hosting, training. *Accept:* signed-off pilot. | Phase 6,7 |

### Dependency order
```
M0 → M1 → M2 → M3 → M4 → M5 → M6
                      ↘         ↘
                       M7 ──────→ M8
M9 (parallel, hardware-gated)        M10 (after M5–M8 stable)
```

---

## 10. Open Questions (need programme input, not blocking M0–M3)

1. **SMS/USSD provider** — Africa's Talking, a local aggregator, or e-Gov gateway? Affects M6 driver.
2. **Hosting specifics at the e-Government data center** — OS, PostgreSQL version, container vs VM,
   outbound access for SMS. Affects M0 infra and M10.
3. **Package quantities & subsidy rules** — exact fertilizer/seed quantities per package, and whether
   allocation is per-farmer or per-group (work plan says "per farmer or per group"). Affects M4.
4. **Voucher channel** — QR primary, SMS code fallback, or both? Affects voucher_code/qr_payload use.
5. **Who accredits agro-dealers** and the device-distribution model. Affects M5.
6. **National ID verification** — is there an external NRB API to verify against, or format check only?

---

## 11. Immediate Next Step — Milestone 0

On approval, M0 does:
1. Scaffold `app.backend/` (Laravel 13, Sanctum, spatie, PostgreSQL), `docker-compose.yml` (pg + redis + mailpit).
2. Migrate `app.frontend/` to TypeScript; replace demo auth with real `/auth/login`; introduce typed API client.
3. Seed geography (districts → EPAs → sections) and an admin user.
4. **Acceptance:** `docker compose up`, log in with a seeded admin against the live API, land on the shell.

> We do not start M0 coding until this plan is approved and the frontend lib choice (MUI) is confirmed.
