import axios from "axios";

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || "http://localhost:8000/api"
});

api.interceptors.request.use((config) => {
  const raw = localStorage.getItem("evoucher_auth");
  if (raw) {
    try {
      const { token } = JSON.parse(raw);
      if (token) config.headers.Authorization = `Bearer ${token}`;
    } catch {}
  }
  return config;
});

const USE_MOCK = (import.meta.env.VITE_USE_MOCK || "true") === "true";

const db = {
  groups: [
    { id: "G001", name: "Chimwemwe Club", district: "Lilongwe", epa: "Area 18", section: "Kawale", leaderName: "Mary Banda", leaderPhone: "0999-000-111" },
    { id: "G002", name: "Tiyeni Cooperative", district: "Blantyre", epa: "Chileka", section: "Chirimba", leaderName: "Peter Phiri", leaderPhone: "0888-123-456" }
  ],
  farmers: [],
  vouchers: [],
  redemptions: [],
  users: [
    { id: "U001", username: "admin", role: "admin", fullName: "System Admin", active: true, createdAt: "2026-01-01T00:00:00.000Z" },
    { id: "U002", username: "officer", role: "officer", fullName: "Registration Officer", active: true, createdAt: "2026-01-01T00:00:00.000Z" },
    { id: "U003", username: "dealer", role: "dealer", fullName: "Agro Dealer", active: true, createdAt: "2026-01-01T00:00:00.000Z" }
  ]
};

function uid(prefix) {
  return `${prefix}-${Math.random().toString(16).slice(2, 10).toUpperCase()}`;
}

function ok(data) {
  return Promise.resolve({ data });
}

function fail(message, status = 400) {
  const err = new Error(message);
  err.response = { status, data: { message } };
  return Promise.reject(err);
}

function parseQuery(path) {
  const i = path.indexOf("?");
  if (i === -1) return { pathname: path, query: {} };
  const pathname = path.slice(0, i);
  const qs = path.slice(i + 1);
  const query = {};
  for (const part of qs.split("&")) {
    const [k, v] = part.split("=");
    query[decodeURIComponent(k)] = decodeURIComponent(v || "");
  }
  return { pathname, query };
}

export async function apiGet(path, params) {
  if (!USE_MOCK) return api.get(path, { params });

  const { pathname, query } = parseQuery(path);

  if (pathname === "/groups") return ok(db.groups);

  if (pathname === "/farmers") return ok(db.farmers);

  if (pathname === "/farmers/search") {
    const nationalId = (params?.nationalId || query.nationalId || "").trim();
    if (!nationalId) return fail("nationalId is required", 400);
    const existing = db.farmers.find((f) => String(f.nationalId).trim() === nationalId);
    return ok({ found: !!existing, farmer: existing || null });
  }

  if (pathname === "/users") return ok(db.users);

  if (pathname === "/stats") {
    const issued = db.vouchers.length;
    const redeemed = db.redemptions.length;
    const registered = db.farmers.length;
    return ok({
      registeredFarmers: registered,
      vouchersIssued: issued,
      vouchersRedeemed: redeemed,
      redemptionRate: issued === 0 ? 0 : Math.round((redeemed / issued) * 100)
    });
  }

  if (pathname === "/reports/summary") {
    const byDistrict = {};
    db.farmers.forEach((f) => {
      byDistrict[f.district] = (byDistrict[f.district] || 0) + 1;
    });
    return ok({
      byDistrict,
      vouchers: db.vouchers,
      redemptions: db.redemptions
    });
  }

  return fail(`Unknown GET ${path}`, 404);
}

export async function apiPost(path, body) {
  if (!USE_MOCK) return api.post(path, body);

  if (path === "/groups") {
    const group = {
      id: uid("G"),
      createdAt: new Date().toISOString(),
      ...body
    };
    const exists = db.groups.some((g) => g.name.toLowerCase().trim() === String(group.name).toLowerCase().trim()
      && g.district.toLowerCase().trim() === String(group.district).toLowerCase().trim());
    if (exists) return fail("A group with the same name in this district already exists.", 409);

    db.groups.unshift(group);
    return ok(group);
  }

  if (path === "/farmers") {
    const farmer = {
      id: uid("F"),
      createdAt: new Date().toISOString(),
      ...body
    };

    if (db.farmers.some((f) => String(f.nationalId).trim() === String(farmer.nationalId).trim())) {
      return fail("Farmer with this National ID already exists.", 409);
    }
    db.farmers.unshift(farmer);
    return ok(farmer);
  }

  if (path === "/users") {
    const user = {
      id: uid("U"),
      createdAt: new Date().toISOString(),
      active: true,
      ...body
    };
    if (!user.username || !user.role) return fail("username and role are required", 400);
    if (db.users.some((u) => u.username.toLowerCase().trim() === String(user.username).toLowerCase().trim())) {
      return fail("Username already exists.", 409);
    }
    db.users.unshift(user);
    return ok(user);
  }

  if (path === "/vouchers/allocate") {
    const { farmerId, packageType } = body;

    const farmer = db.farmers.find((f) => f.id === farmerId);
    if (!farmer) return fail("Farmer not found.", 404);

    const voucher = {
      id: uid("V"),
      farmerId,
      packageType,
      code: uid("VC"),
      status: "ISSUED",
      issuedAt: new Date().toISOString()
    };
    db.vouchers.unshift(voucher);
    return ok(voucher);
  }

  if (path === "/dealer/validate") {
    const { code } = body;
    const v = db.vouchers.find((x) => x.code === code);
    if (!v) return fail("Voucher not found.", 404);
    if (v.status === "REDEEMED") return fail("Voucher already redeemed.", 409);

    const farmer = db.farmers.find((f) => f.id === v.farmerId);
    return ok({ voucher: v, farmer });
  }

  if (path === "/dealer/redeem") {
    const { code, dealerName } = body;
    const v = db.vouchers.find((x) => x.code === code);
    if (!v) return fail("Voucher not found.", 404);
    if (v.status === "REDEEMED") return fail("Voucher already redeemed.", 409);

    v.status = "REDEEMED";

    const redemption = {
      id: uid("R"),
      code,
      voucherId: v.id,
      dealerName,
      redeemedAt: new Date().toISOString()
    };
    db.redemptions.unshift(redemption);
    return ok({ voucher: v, redemption });
  }

  return fail(`Unknown POST ${path}`, 404);
}
