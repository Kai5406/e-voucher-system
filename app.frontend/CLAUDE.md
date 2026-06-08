# E-Voucher Frontend — Working Principles

Canonical guide for any Claude/dev working in `app.frontend`. Read before writing code.
This is the **frontend**; the Laravel API has its own `app.backend/CLAUDE.md`.

---

## 0. North star — match Filament

**FilamentPHP's admin UX is the design north star.** Match it as closely as possible — resource structure (List/Create/View/Edit), navigation groups, table + header/row actions, form layout, page chrome. Default to Filament's conventions; **be creative only where it genuinely improves on Filament**, never gratuitously. When unsure how something should look or behave, ask "what would Filament do?" and do that.

(Backend mirror: business logic lives in **service classes**, controllers stay thin — see `app.backend`.)

---

## 1. Stack (ground truth)

- **React 18 + Vite + TypeScript**, **MUI v5** with a custom theme, **react-router-dom v6**.
- Forms: **react-hook-form** + **zod** (prefer zod over yup for new code).
- Charts: **chart.js** + **react-chartjs-2**.
- Tests: **vitest** + **@testing-library/react** (jsdom).
- Backend: **Laravel API** at `${VITE_API_BASE_URL}` (default `https://e-voucher-backend.test/api`), versioned under `/v1`. Auth = **Sanctum bearer token** in the `Authorization` header.
- Build is type-checked: `build` runs `tsc --noEmit && vite build`.

Commands: `npm run dev` · `npm run build` · `npm run typecheck` · `npm test` (`npx vitest run` for one-shot).

---

## 2. MUI icons — the one hard rule ⚠️

**Always import icons from the per-icon ESM path:**

```ts
import DashboardIcon from "@mui/icons-material/esm/Dashboard";
```

- ❌ `from "@mui/icons-material/Dashboard"` → resolves to a **CJS** file (no `exports` map); Vite 8's dev pre-bundle mangles the default interop → runtime `Element type is invalid ... got: object`.
- ❌ `import { Dashboard } from "@mui/icons-material"` (barrel) → pulls in ~2k icons → **7-minute** dev/test startup.
- ✅ `from "@mui/icons-material/esm/Dashboard"` → clean ESM `export default`, only the used icon is bundled. Fast + correct.

Types for the `/esm/*` paths are provided by [src/mui-icons-esm.d.ts](src/mui-icons-esm.d.ts) (the package ships no `.d.ts` under `/esm`). Don't delete it.

---

## 3. Resource architecture (Filament-style, done in React)

Each domain entity is a **resource** with List / Create / View / Edit pages — mirroring Filament — but pages are explicit files that compose shared building blocks. We get Filament's consistency without its rigidity.

### Folder layout (one folder per resource)

```
src/features/<resource>/        e.g. features/users/
  pages/
    <Resource>ListPage.tsx       index of the module (the table)
    <Resource>CreatePage.tsx
    <Resource>ViewPage.tsx
    <Resource>EditPage.tsx
  components/
    <Resource>Form.tsx           shared by Create + Edit (single source of truth)
    columns.tsx                  DataGrid column defs used by the list
  api.ts                         typed API calls for this resource
  types.ts                       resource domain types
  schema.ts                      zod schema + default values (shared by the form)
  resource.tsx                   ResourceConfig descriptor (see below)
  index.ts                       barrel re-export
```

### Share resources wherever possible

- **Form** component is shared between Create and Edit; the difference is the submit handler (POST vs PATCH) and initial values.
- **zod schema** + **column defs** + **api.ts** + **types.ts** are defined once and imported by all pages of that resource.
- Cross-resource generic UI lives in `src/components/resource/` (e.g. `ResourceTable`, `PageHeader`, `FormDrawer`, `ConfirmDialog`). Build these once; resources consume them.

### ResourceConfig descriptor (drives nav + routes)

Every resource exports a config; a central registry turns configs into both navigation and routes — so adding a resource wires up its menu item and URLs automatically.

```ts
// src/resources/types.ts
export interface ResourceConfig {
  name: string;                 // "users"
  routeBase: string;            // "/users"
  label: { singular: string; plural: string };
  icon: React.ComponentType;    // from @mui/icons-material/esm/*
  navGroup: NavGroupId;         // which collapsible group it lives under
  navSort?: number;
  roles?: Role[];               // RBAC: who sees/accesses it
  pages: {
    list: React.ComponentType;
    create?: React.ComponentType;
    view?: React.ComponentType;
    edit?: React.ComponentType;
  };
}
```

```
src/resources/
  types.ts        ResourceConfig, NavGroup, FieldDef
  registry.ts     resources: ResourceConfig[]  ← the single list of all resources
  routes.tsx      maps registry → <Route> tree
  navigation.ts   maps registry → grouped, role-filtered nav tree
```

---

## 4. Routing conventions (Filament parity)

The **List page is the module index**. Per resource:

| URL | Page |
|---|---|
| `/<resource>` | List (index) |
| `/<resource>/create` | Create |
| `/<resource>/:id` | View |
| `/<resource>/:id/edit` | Edit |

Nav items link to `/<resource>` (the list). Routes are generated from the registry — don't hand-maintain a parallel route list.

---

## 5. Navigation (collapsible groups)

- Sidebar nav is organized into **collapsible groups** (Filament-style). Group open/closed state persists in `localStorage`; a group containing the active route auto-expands.
- Groups and items are **role-filtered** from the registry — never render an item the user can't access.
- Proposed groups (adjust as modules land):
  - **Overview** — Dashboard
  - **Registration** — Groups, Farmers
  - **Vouchers** — Seasons & Packages, Voucher Allocation
  - **Redemption** — Agro-dealers, Redemptions
  - **Oversight** — Reports, Fraud Alerts
  - **Administration** — Users, Settings

---

## 6. Layout / shell

- **Top bar: full-bleed**, spans the entire viewport width, fixed at top (~64px). Holds the brand mark, active-season selector, notifications, and the user menu.
- **Sidebar: floating** — a detached rounded card *below* the top bar, with margin on all sides (does **not** touch the top, bottom, or left edge), its own shadow and internal scroll. Height ≈ `calc(100vh - topbarH - 2*gap)`, sticky.
- **Main content** scrolls independently to the right of the sidebar, with comfortable padding; page content sits on the themed background so the floating sidebar and content cards read as distinct surfaces.
- Optional: a sidebar mini/collapse toggle in the top bar (icons-only rail). Implement after the base shell.

---

## 7. Typography & theme

- The **theme is the single source of the app's feel** — [src/theme.ts](src/theme.ts). Customize there, not with ad-hoc inline styles or Tailwind.
- Fonts (loaded in `index.html`): **Albert Sans** for headings/display, **Manrope** for body/UI. Headings (`h1`–`h6`) already map to Albert Sans in the theme.
- Use typography expressively: large bold Albert Sans page titles and dashboard stat numbers; tiny **uppercase, letter-spaced, muted** labels for nav group headers and section eyebrows; Manrope for tables, forms, and body. Lean into weight and size contrast — this app should feel crafted, not default-MUI.
- Palette: **UNDP blue** primary (`#006eb6` · dark `#004f88` · light `#4a9fdb`), maize accent (`#f9a825`), soft cool background (`#f1f5f9`). Active nav item = primary-tinted pill. (Note: this swap happened in Phase 1 of the stakeholder redesign — there may still be stale "agriculture green" wording in unrelated docs.)

---

## 8. Resource UI standard (replicate across every resource)

The **Users** resource is the reference implementation. Reuse the shared primitives in `src/components/resource/` — don't re-roll per page:

- **PageHeader** — ~20px Albert Sans title, optional subtitle, chevron breadcrumbs. List pages put their primary action in the toolbar, not here.
- **ListToolbar** — sits **inside** the table card (passed via `ResourceTable`'s `toolbar` prop): search on the left, primary actions on the right.
- **ResourceTable** — outlined card wrapping the DataGrid + optional toolbar header. Tight density (rowHeight 44, 13px body, 10.5px uppercase letter-spaced headers), row hover, no cell focus outline. One unified card surface per list.
- **Identity cells** — when a row is "a person/thing with a name", combine into one cell: initials avatar + primary name + muted secondary line (email, code, etc.). See `UsersListPage` Name column.
- **FormField** — shadcn-style field: **label on top**, compact `size="small"` control with `hiddenLabel`, helper/error below. Use for every form input.
- **ConfirmDialog** — destructive confirmations.

**Density & feel:** inputs are compact (`size="small"`, ~38px) with a green focus ring — set globally in `theme.ts`, never restyle per field. Cards are bordered, low-elevation, radius ~12; buttons radius 8.

**Forms:** `react-hook-form` + `zodResolver`; the zod schema (`schema.ts`) is shared by Create and Edit. One `<XForm>` per resource reused by both pages (mode/defaults passed in). Map Laravel 422 `errors` back onto fields via `setError`.

**Type scale:** page title `h5` · section title `h6`/`subtitle1` · body & tables 14px (Manrope) · field labels 13px/600 · table headers & eyebrows 11.5–12px uppercase, letter-spaced, muted.

---

## 9. API & data

- One typed client in [src/lib/api.ts](src/lib/api.ts) (axios instance + bearer interceptor). Resource calls live in each `features/<resource>/api.ts` and use it.
- Response shape: Laravel API Resources return `{ data: ... }`; unwrap in the resource api layer, not in components.
- `VITE_USE_MOCK` toggles the legacy in-memory mock ([src/services/api.js](src/services/api.js)) for pages **not yet migrated**. Auth always hits the real backend. Migrate a page off the mock when you convert it to a resource.

---

## 10. TypeScript & conventions

- `strict` is on. No `any` — use `unknown` + narrowing, or proper types. Types colocated in the resource's `types.ts`.
- New code is `.ts`/`.tsx`. Legacy `.jsx` pages remain until migrated (allowed via `allowJs`); convert per resource, don't bulk-rewrite.
- Components: `PascalCase` files. Hooks: `useX`. One component per file for pages.
- Imports: prefer named MUI component imports from `@mui/material`; icons from `@mui/icons-material/esm/*` (see §2).

---

## 11. Auth & RBAC

- `useAuth()` ([src/context/AuthContext.tsx](src/context/AuthContext.tsx)) exposes `user` (`Session` with `role`/`roles`/`permissions`), `login`, `logout`.
- Gate routes with `<ProtectedRoute roles={[...]}>`; gate nav/resources via `ResourceConfig.roles`. Roles: `admin` | `officer` | `dealer` | `mne`.

---

## 12. Testing

- Co-locate or use `__tests__`. Smoke-test that key pages render; unit-test schemas and pure logic.
- Wrap rendered components in the providers they need (ThemeProvider, BrowserRouter, AuthProvider).
- Run `npx vitest run` before declaring UI work done.

---

## 13. Don't repeat these (lessons already paid for)

- MUI icons: `/esm/*` only (§2).
- Vite 8 uses **Rolldown** for builds and its alias plugin **ignores regex `$1` capture replacements** — don't try to fix module resolution with a regex alias; fix at the import or with a plugin/declaration.
- Adding brand-new dependency imports mid dev-session can leave a stale pre-bundle (`got: object`); restart `npm run dev` if so.
