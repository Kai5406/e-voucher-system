# Admin Hierarchy Port — Plan

Porting the Malawi administrative + agricultural-extension hierarchy
(`Region → District → TA → GVH → Village` and `District → EPA → Section`)
from the **`fisp_registration_db2`** Postgres database into this e-voucher
system as a primary seeder, and refactoring every place that currently
holds these as free text to use foreign keys.

Scope (per stakeholder): **7 districts** — `BLK` Balaka · `LLE` Lilongwe East ·
`LLW` Lilongwe West · `DAE` Dowa East · `DAW` Dowa West · `MZN` Mzimba North ·
`MZS` Mzimba South — and **all** their cascading children.

---

## 1. Source: what's actually in `fisp_registration_db2`

41 tables. Eight matter to us:

```
regions  (code,name)
  └── districts  (code,name,region_ulid)
        ├── traditional_authorities  (code,name,district_ulid)        ← TA
        │     └── group_village_heads  (code,name,ta_ulid)            ← GVH
        │           └── villages  (code,name,gvh_ulid)
        │
        └── extension_planning_areas  (code,name,district_ulid)       ← EPA
              └── sections  (code,name,epa_ulid)

          section_villages  (section_ulid, village_ulid)              ← M:N pivot
```

> ⚠️ **The hierarchy is NOT a single linear chain.**
> The requirement was stated as *"District → EPA → TA → GVH → Village → Section"*,
> but in the source data **TA and EPA are siblings under District**, not
> parent and child. **TA → GVH → Village** is the *administrative* chain
> (traditional/political); **EPA → Section** is the *agricultural extension*
> chain (Ministry of Agriculture's field structure). They meet again at the
> bottom via `section_villages`, a many-to-many pivot.
>
> A farmer therefore has two anchor FKs at the leaves: **one Village**
> (which fixes GVH → TA → District) and **one Section** (which fixes
> EPA → District). The form UI can still present this as a cascading
> sequence — but the storage shape must be the parallel-chain model.

All source tables use **ULID PKs** (`character(26)`) and have `code` (unique) +
`name` columns.

---

## 2. Counts for the 7 target districts

| Code | District       | EPAs | TAs | GVHs | Villages | Sections | Villages w/ section |
|------|----------------|-----:|----:|-----:|---------:|---------:|--------------------:|
| BLK  | Balaka         |    6 |  20 |  187 |      932 |       83 |    68  (7.3%)       |
| DAE  | Dowa East      |    4 |   3 |  317 |    1,429 |       53 |   380 (26.6%)       |
| DAW  | Dowa West      |    8 |   6 |  383 |    1,663 |       81 |   431 (25.9%)       |
| LLE  | Lilongwe East  |   11 |  15 |  538 |    1,507 |      128 |   121  (8.0%)       |
| LLW  | Lilongwe West  |   23 |  20 |  881 |    1,807 |      211 |   189 (10.5%)       |
| MZN  | Mzimba North   |   13 |   6 |  507 |    1,404 |       98 |   123  (8.8%)       |
| MZS  | Mzimba South   |   13 |   8 |  303 |    1,521 |      117 |   210 (13.8%)       |
| —    | **Totals**     |  78 | 78 | 3,116 |  10,263 |      771 |  1,522 (14.8%)      |

Regions covered: **3** (North: MZN, MZS · Central: LLE, LLW, DAE, DAW · South: BLK).

### 2.1 Data quality flags

- **Sparse Section ↔ Village pivot.** Only ~15% of villages have any
  `section_villages` row across the 7 districts. The remaining 85% have a
  GVH/TA/District chain but no resolvable Section. We must decide: (a) make
  `section_id` nullable on a farmer when no pivot row exists, (b) backfill
  the gaps manually, or (c) treat villages-without-section as ineligible at
  registration.
- **Duplicate Mzimba row** in source: there's both `MZS` and a lowercase
  `mzs` (same name "Mzimba south/South"). De-dupe to a single canonical row
  in the port (uppercase code wins).
- **Source `code` columns are ULID-prefixed** (`TA-…`, `EPA-…`, `GVH-…`,
  `VIL-…`, `SEC-…`). Keep them — they're already unique and stable.

---

## 3. Proposed e-voucher data model

### 3.1 New tables

All UUID PKs (matches our existing convention; not ULID — we map source ULID
to UUID once during the seed). All have `code` (unique, kept from source) +
`name`.

| Table                    | FKs                              | Notes                              |
|--------------------------|----------------------------------|------------------------------------|
| `regions`                | —                                | 3 rows                             |
| `districts`              | `region_id`                      | **Reuse existing table** — add `region_id`, link the 7 we keep |
| `extension_planning_areas` | `district_id`                  | ~78 rows                           |
| `traditional_authorities`| `district_id`                    | ~78 rows                           |
| `group_village_heads`    | `ta_id`                          | ~3,116 rows                        |
| `villages`               | `gvh_id`                         | ~10,263 rows                       |
| `sections`               | `epa_id`                         | ~771 rows                          |
| `section_village`        | `section_id`, `village_id` (PK both) | Pivot, ~1,522 rows for targets |

All FKs `ON DELETE RESTRICT` (admin units are reference data — never
soft-delete cascade into farmers). Index every FK column.

### 3.2 Where the location FKs sit on operational records

A farmer's geography is fully described by `(village_id, section_id)`.
Everything else (GVH, TA, EPA, District, Region) is derivable via joins.
Storing all six on every row is denormalization that creates an integrity
trap (`village.gvh.ta.district_id` may diverge from the stored
`district_id`). **Store only the leaves; project the path in resources and
reports.**

| Model                | New FK columns                                | Old columns to drop                          |
|----------------------|-----------------------------------------------|----------------------------------------------|
| `farmers`            | `village_id` (req), `section_id` (req*)       | — (farmer had no location today; inherits from group) |
| `groups`             | `village_id` (req), `section_id` (req*)       | `epa` (string), keep `district_id` until backfill, then drop |
| `agro_dealers`       | `village_id` (req), `section_id` (req*)       | `epa` (string), keep `district_id` until backfill, then drop |

> `*` `section_id` is `NULL`-allowed if the data-quality decision in §2.1 lands
> on (a). Otherwise required at the request layer.

Routes/queries that filtered by `(district, epa)` today become joins
through `villages → group_village_heads → traditional_authorities →
districts` (admin path) or `sections → extension_planning_areas →
districts` (extension path). For list filtering, expose a single
`district_id` query param backed by a denormalized `district_id` mirror
column on `farmers/groups/agro_dealers` — cheap to maintain via an
observer, cheap to index, and stops the joins from blowing up the lists.

### 3.3 Why not put all 6 FKs on the farmer?

That's the FISP `beneficiaries` shape (TA, GVH, Village, Section all stored
directly). Pros: every join is one hop; reports trivially group by any
level. Cons: 4 FKs to keep coherent on every write; bug-prone if the
village's GVH changes upstream. **Recommendation: store leaves only +
denormalized `district_id` mirror for filter performance.** If reports get
slow, materialize a `farmer_location_view` (Postgres view or matview)
later.

---

## 4. Seeder design

### 4.1 Storage: CSVs committed to the repo

Mirror the existing `database/data/districts.csv` pattern. New files under
`app.backend/database/data/admin_units/`:

```
regions.csv                   3 rows
districts.csv                 7 rows (overwrites existing 28-row file? — see §4.4)
extension_planning_areas.csv  78 rows
traditional_authorities.csv   78 rows
group_village_heads.csv       3,116 rows
villages.csv                  10,263 rows
sections.csv                  771 rows
section_village.csv           1,522 rows
```

~16,000 data rows, ~1.5 MB on disk. Reviewable in Excel, diff-able in git,
no DB dependency at deploy time. **CSVs are the single source of truth in
the repo**; `fisp_registration_db2` is the upstream we synced from once
(documented in §4.3).

### 4.2 New seeder class

`AdminUnitsSeeder` (replaces / supersedes `DistrictsSeeder`). Loads in
dependency order, idempotent via `upsert` on the unique `code`:

```php
1. Regions       (code, name)
2. Districts     (code, name, region_code)              → resolve region_id
3. EPAs          (code, name, district_code)            → resolve district_id
4. TAs           (code, name, district_code)            → resolve district_id
5. Sections      (code, name, epa_code)                 → resolve epa_id
6. GVHs          (code, name, ta_code)                  → resolve ta_id
7. Villages      (code, name, gvh_code)                 → resolve gvh_id
8. SectionVillage (section_code, village_code)          → resolve both
```

CSVs carry the parent's `code` (human-readable), not the UUID. The seeder
resolves codes to UUIDs in memory — keeps the CSV portable and reviewable.

### 4.3 One-time export script

A standalone PHP artisan command (`admin-units:sync-from-fisp`) that reads
from a configurable second connection to `fisp_registration_db2`, filters
to the 7 target districts, regenerates the 8 CSVs in
`database/data/admin_units/`. **Not run on deploy** — only when we want to
refresh from upstream. Commit the resulting CSVs.

### 4.4 Reconciling with existing `DistrictsSeeder`

The existing `DistrictsSeeder` ships **28** districts (every Malawi district).
The new requirement is **7**. Options:

- **A: Replace** — `AdminUnitsSeeder` ships only the 7 districts. Cleaner
  but blocks any future expansion to other districts without code changes.
- **B: Keep all 28, mark 7 as "in scope"** — adds `is_active` boolean
  on `districts`. Lets a future season widen scope by toggling a flag.
  CSVs for child levels still ship only for the 7.

**Recommendation: B.** Cheap, future-proof, and the UI can hide inactive
districts trivially.

---

## 5. Refactor surface

### 5.1 Backend — files that hold `epa` as a string today

| File | Today | After |
|------|-------|-------|
| `app/Models/Group.php` | `'epa'` fillable | drop, add `village_id`, `section_id` |
| `app/Models/AgroDealer.php` | `'epa'` fillable | drop, add `village_id`, `section_id` |
| `app/Models/Farmer.php` | (no location today) | add `village_id`, `section_id` |
| `app/Http/Requests/Api/V1/GroupValidationRules.php` | `'epa' => 'string'` | `'village_id' => 'exists:villages,id'`, `'section_id' => 'exists:sections,id'` |
| `app/Http/Requests/Api/V1/Store/UpdateAgroDealerRequest.php` | `'epa' => 'string'` | same |
| `app/Http/Requests/Api/V1/Store/UpdateFarmerRequest.php` | (none) | add the two |
| `app/Http/Resources/GroupResource.php` | exposes `epa` string | expose `village`, `section`, project `epa`, `ta`, `district` via includes |
| `app/Http/Resources/FarmerResource.php` | reads `group->epa` | read `farmer->village`/`section` (or via group, depending on §3.3 decision) |
| `app/Http/Resources/AgroDealerResource.php` | `epa` string | same as group |
| `app/Http/Controllers/Api/V1/GroupController.php` | filters/sort include `epa` string | swap to FK + joined name lookup |
| `app/Http/Controllers/Api/V1/AgroDealerController.php` | same | same |
| `app/Http/Controllers/Api/V1/FarmerController.php` | CSV export `EPA` column reads `group->epa` | join through farmer's village |
| `app/Http/Controllers/Api/V1/VoucherController.php` | passes `epa` in slip payload | derive from group's village → EPA |
| `database/seeders/DemoDataSeeder.php` | seeds groups + dealers with `epa` strings | replace with realistic `(village_id, section_id)` picks from the 7 districts |
| `tests/Feature/*` (12 files) | every fixture has `'epa' => 'Area 18'` | seed Pest helpers `testVillage()`, `testSection()` mirroring `testDistrict()` |
| `app/Http/Controllers/Api/V1/StatsController.php` / `ReportsController.php` | groups by `district` | groups can now drill EPA / TA / Village |

### 5.2 Backend — new code

- 7 new models: `Region`, `Epa`, `TraditionalAuthority`, `GroupVillageHead`,
  `Village`, `Section`. (`District` already exists.)
- 7 new controllers OR one read-only `LocationLookupController` with
  endpoints for each level. **Recommend the latter** — these are pure
  reference lookups, no CRUD.
- New cascading lookup endpoints (cache-warmed):
  ```
  GET /api/v1/locations/regions
  GET /api/v1/locations/districts?region_id=…
  GET /api/v1/locations/epas?district_id=…
  GET /api/v1/locations/tas?district_id=…
  GET /api/v1/locations/gvhs?ta_id=…
  GET /api/v1/locations/villages?gvh_id=…
  GET /api/v1/locations/sections?epa_id=…
  GET /api/v1/locations/sections-for-village?village_id=…   ← reverse pivot
  ```
- New permission node: `locations.view` (admin/officer/M&E read; dealer no).
- New observer (or event listener) that mirrors `village.gvh.ta.district_id`
  onto `groups.district_id` / `farmers.district_id` / `agro_dealers.district_id`
  on save, per §3.2.

### 5.3 Frontend — files that hold `epa` as a string today

| File | Today | After |
|------|-------|-------|
| `features/groups/types.ts` | `epa: string` | `village_id`, `section_id`, plus nested `village`, `section` for display |
| `features/groups/schema.ts` | `epa: z.string()` | `village_id: z.string().uuid()`, `section_id: z.string().uuid().nullable()` |
| `features/groups/components/GroupForm.tsx` | free-text "EPA" field | **Cascading dropdown** (see §6) |
| `features/farmers/types.ts` | `epa?: string` (via group) | drop, derive from village |
| `features/farmers/components/FarmerForm.tsx` + `FarmerCreateDrawer.tsx` | none — implicit via group | new "Location" FormSection if farmer-level FKs, else read-only echo from group |
| `features/dealers/types.ts` + `schema.ts` + `DealerForm.tsx` | `epa: string` | same cascade as group |
| `features/redemptions/portal/types.ts` + `ReviewScreen.tsx` | shows `epa` string | shows joined `village` / `epa` name |
| `features/groups/pages/GroupViewPage.tsx`, `GroupsListPage.tsx`, `GroupEditPage.tsx` | render `epa` | render full chain (chip stack: District · EPA · TA · Village · Section) |
| `features/dealers/pages/*ListPage/ViewPage/CreatePage/EditPage` | same | same |
| `services/api.js` (mock) | hardcoded EPA strings | drop in favour of real backend |

### 5.4 Frontend — new code

- `features/locations/` resource with:
  - `api.ts` — typed calls to all 8 lookup endpoints
  - `useLocationCascade.ts` — composite hook: pass current selections,
    returns the four lookups (districts, EPAs, TAs, GVHs, villages,
    sections) plus loading/error state, with per-level caching
    (process-wide, same pattern as the existing `useDistricts`)
  - `components/LocationCascade.tsx` — reusable cascading-dropdown widget;
    consumed by GroupForm, FarmerForm, DealerForm
  - `components/LocationChips.tsx` — read-only chip stack for view/edit
    pages

---

## 6. UX: cascading dropdown

Single shared component used in Group form, Farmer form, Dealer form.
Layout in one row (wrap on mobile):

```
[District ▾] → [EPA ▾] → [TA ▾] → [GVH ▾] → [Village ▾] → [Section ▾]
```

Behaviour:
- Selecting a District resets the four right-of-it dropdowns and reloads
  EPAs + TAs for that district.
- Selecting a Village auto-populates GVH/TA/District upstream (read-only
  hint chips) and **filters the Section dropdown** to the
  `sections_for_village(village_id)` pivot — usually 1–3 options. If the
  pivot is empty, fall through to all sections in the District's EPAs with
  a banner: *"This village has no recorded section. Pick the closest
  section served by the local EPA."*
- Selecting a Section auto-populates EPA upstream.
- Both Village and Section are required for submission (or Section is
  nullable per §2.1 decision).
- Type-ahead search on every dropdown (with 10k villages, scrolling is
  not viable). Default to MUI Autocomplete.

---

## 7. Permissions

- `locations.view` — admin, officer, M&E.
- `locations.manage` (future, not implemented now) — would gate the
  `admin-units:sync-from-fisp` artisan command + any in-app editing of
  admin units. **For now** these are seeder-only, never user-edited.

---

## 8. Migration order

10 migrations, can ship as a single PR. None destructive until the very
last one (§ 8.10).

| # | Migration | Purpose |
|---|-----------|---------|
| 1 | `create_regions_table` | + 3 rows seeded |
| 2 | `add_region_id_to_districts` | nullable FK, backfill in seeder |
| 3 | `create_extension_planning_areas_table` | already exists? — check; if so, no-op |
| 4 | `create_traditional_authorities_table` | |
| 5 | `create_group_village_heads_table` | |
| 6 | `create_villages_table` | |
| 7 | `create_sections_table` | |
| 8 | `create_section_village_table` | M:N pivot |
| 9 | `add_village_section_to_groups_and_dealers` | new FK cols, **nullable** initially |
| 10 | `add_village_section_to_farmers` | new FK cols, **nullable** initially |

Backfill step (one-off seeder or artisan command):
- For every existing group/dealer/farmer, attempt to map the old
  `(district, epa)` text to `(village_id, section_id)`. If unique match
  found, fill in. Otherwise flag for manual cleanup.

A follow-up migration (separate PR, after backfill clean) drops the
old `epa` string columns and tightens FKs to `NOT NULL`.

---

## 9. Testing

- `AdminUnitsSeederTest` — full graph loads, FK chain is valid, code
  uniqueness holds, the 7 district counts match the table in §2.
- Update `tests/Pest.php` helpers: `testVillage()`, `testSection()` like
  the existing `testDistrict()`.
- Sweep every fixture in `tests/Feature/*` that currently has
  `'epa' => 'Area 18'`.
- New Feature tests:
  - `LocationLookupTest` — every cascade endpoint returns the right
    children, respects permissions.
  - `FarmerLocationTest` — creating a farmer with invalid
    `(village_id, section_id)` is rejected; the village/section pair
    must exist in `section_village` (when section is required).
  - `LocationDenormMirrorTest` — saving a group/farmer mirrors
    `district_id` correctly.

---

## 10. Suggested phasing

1. **Land the schema + seeder** (this plan, behind a feature flag if needed).
   Tables exist, lookups work, but **nothing in the app uses them yet**.
   Greenfield, low risk.
2. **Wire cascading dropdown into Group form**, keep `epa` string column
   filled from the chosen EPA name (dual-write). Backfill old groups.
3. **Same for Dealer form**.
4. **Add location FK to Farmer**, with a friendly "inherit from group"
   default in the create drawer. Officers can override per-farmer.
5. **Make FKs `NOT NULL`** in a follow-up migration after backfill is
   audited.
6. **Drop the `epa` string columns** — final cleanup.
7. **Reports** drill-down: gain TA / GVH / Village breakdowns for free
   once data is in.

Each step is independently shippable and reversible.

---

## 11. Open questions for the stakeholder

1. **Section nullability.** ~85% of source villages have no
   `section_villages` row. Block registration? Allow null? Backfill
   manually? (§2.1)
2. **Farmer-level vs Group-inherited location.** Should every farmer
   carry their own `(village_id, section_id)`, or do they inherit from
   the group's anchor? FISP does per-beneficiary; current e-voucher
   inherits. (§3.2 / §3.3)
3. **Districts in scope.** Hard-cut to 7, or ship all 28 with a
   `is_active` toggle? (§4.4 — recommendation: B)
4. **Code style.** Keep source's ULID-prefixed codes (`TA-…`, `EPA-…`,
   `VIL-…`) or generate friendlier ones? Recommendation: keep — they're
   stable and uniquely traceable back to FISP.
5. **Reverse sync.** Will any new villages/GVHs be authored in
   e-voucher and pushed back to FISP, or is FISP one-way upstream? If
   one-way, we never need a write endpoint. Recommendation: read-only
   from the app for now.

---

## 12. Appendix — DB connection used for research

- Source DB: `fisp_registration_db2` on the existing local Postgres
  (`127.0.0.1:5432`, same credentials as `e_voucher_db`).
- Inspection done with `psql` against the live schema 2026-06-11.
- No data was modified.
