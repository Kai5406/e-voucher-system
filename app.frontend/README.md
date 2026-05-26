# e-Voucher Frontend (V2)

React (Vite) frontend for the e-Voucher system with:
- Farmer registration + **National ID de-dup search**
- Group registration
- Admin dashboard
- Voucher allocation
- Agro-dealer portal (validate + redeem)
- Reporting dashboard + CSV export
- User management (create users + assign roles)
- Role-based access control (Admin / Registration Officer / Dealer)
- Built-in **Mock API** (runs without backend)
- Tests (Vitest + React Testing Library)

## 1) Install & run

```bash
npm install
npm run dev
```

Open the printed local URL (usually http://localhost:5173).

## 2) Demo login

Use the Login page (no password in demo).
- Admin: can access everything
- Officer: dashboard, farmer registration, group registration, reports
- Dealer: agro-dealer portal only

## 3) Workflow (with mock API enabled by default)

1. Login as Admin or Officer → register a Group (optional)
2. Login as Admin or Officer → register a Farmer
   - Use the “Search by National ID” tool to check duplicates
3. Login as Admin → allocate voucher to the farmer
4. Login as Dealer → validate voucher code → redeem
5. Login as Admin/Officer → reports and export CSV

## 4) Connect to your real backend

Create `.env` in the project root:

```env
VITE_USE_MOCK=false
VITE_API_BASE_URL=http://localhost:8000/api
```

Expected endpoints:
- GET `/api/groups`
- POST `/api/groups`
- GET `/api/farmers`
- GET `/api/farmers/search?nationalId=...`
- POST `/api/farmers`
- POST `/api/vouchers/allocate`
- POST `/api/dealer/validate`
- POST `/api/dealer/redeem`
- GET `/api/stats`
- GET `/api/reports/summary`
- GET `/api/users`
- POST `/api/users`

## 5) Tests

```bash
npm test
```
