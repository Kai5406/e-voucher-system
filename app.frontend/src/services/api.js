import axios from "axios";

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || "http://localhost:8000/api",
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

/**
 * MOCK DATABASE (v2.1)
 * - Groups: chairman + members
 * - Farmers: age + disabilityStatus
 * - Voucher gen + assign
 * - Allocation status (FULL/PARTIAL/NONE)
 * - Dashboard group stats
 */
const db = {
  groups: [
    {
      id: "G001",
      name: "Chimwemwe Club",
      district: "Lilongwe",
      epa: "Area 18",
      section: "Kawale",
      leaderName: "Mary Banda",
      leaderPhone: "0999000111",
      chairman: {
        fullName: "Mary Banda",
        phone: "0999000111",
        nationalId: "AB12CD34",
        thumbRef: "TH-001",
      },
      members: [
        {
          fullName: "John Phiri",
          nationalId: "ZX12CV34",
          phone: "0888123456",
          age: 34,
          disabilityStatus: "None",
        },
      ],
      createdAt: "2026-01-01T00:00:00.000Z",
    },
    {
      id: "G002",
      name: "Tiyeni Cooperative",
      district: "Blantyre",
      epa: "Chileka",
      section: "Chirimba",
      leaderName: "Peter Phiri",
      leaderPhone: "0888123456",
      chairman: {
        fullName: "Peter Phiri",
        phone: "0888123456",
        nationalId: "MN56OP78",
        thumbRef: "TH-002",
      },
      members: [],
      createdAt: "2026-01-01T00:00:00.000Z",
    },
  ],
  farmers: [],
  vouchers: [],
  redemptions: [],
  users: [
    {
      id: "U001",
      username: "admin",
      role: "admin",
      fullName: "System Admin",
      active: true,
      createdAt: "2026-01-01T00:00:00.000Z",
    },
    {
      id: "U002",
      username: "officer",
      role: "officer",
      fullName: "Registration Officer",
      active: true,
      createdAt: "2026-01-01T00:00:00.000Z",
    },
    {
      id: "U003",
      username: "dealer",
      role: "dealer",
      fullName: "Agro Dealer",
      active: true,
      createdAt: "2026-01-01T00:00:00.000Z",
    },
  ],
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
function normalize(s) {
  return String(s || "").trim().toLowerCase();
}

function allocationStatusForFarmer(farmerId) {
  const types = new Set(
    db.vouchers.filter((v) => v.farmerId === farmerId).map((v) => v.packageType)
  );
  const hasSeed = types.has("SEEDS");
  const hasFert = types.has("FERTILIZER");
  if (hasSeed && hasFert) return "FULL";
  if (hasSeed || hasFert) return "PARTIAL";
  return "NONE";
}

function groupStats() {
  const totalGroups = db.groups.length;
  const byDistrict = {};
  const byDistrictEpa = {};
  for (const g of db.groups) {
    byDistrict[g.district] = (byDistrict[g.district] || 0) + 1;
    byDistrictEpa[g.district] = byDistrictEpa[g.district] || {};
    byDistrictEpa[g.district][g.epa] =
      (byDistrictEpa[g.district][g.epa] || 0) + 1;
  }
  return { totalGroups, byDistrict, byDistrictEpa };
}

export async function apiGet(path, params) {
  if (!USE_MOCK) return api.get(path, { params });

  const { pathname, query } = parseQuery(path);

  // Groups (filter by district, epa, q for name/id)
  if (pathname === "/groups") {
    const district = params?.district ?? query.district;
    const epa = params?.epa ?? query.epa;
    const q = params?.q ?? query.q;

    let rows = [...db.groups];
    if (district) rows = rows.filter((g) => normalize(g.district) === normalize(district));
    if (epa) rows = rows.filter((g) => normalize(g.epa) === normalize(epa));
    if (q) {
      const nq = normalize(q);
      rows = rows.filter(
        (g) => normalize(g.name).includes(nq) || normalize(g.id).includes(nq)
      );
    }
    return ok(rows);
  }

  if (pathname === "/groups/by-id") {
    const id = (params?.id || query.id || "").trim();
    const g = db.groups.find((x) => x.id === id);
    if (!g) return fail("Group not found.", 404);
    return ok(g);
  }

  // Farmers (optionally by group)
  if (pathname === "/farmers") {
    const groupId = params?.groupId ?? query.groupId;
    let rows = [...db.farmers].map((f) => ({
      ...f,
      allocationStatus: allocationStatusForFarmer(f.id),
    }));
    if (groupId) rows = rows.filter((f) => f.groupId === groupId);
    return ok(rows);
  }

  // Dedup search by National ID
  if (pathname === "/farmers/search") {
    const nationalId = (params?.nationalId || query.nationalId || "").trim();
    if (!nationalId) return fail("nationalId is required", 400);
    const existing = db.farmers.find(
      (f) => String(f.nationalId).trim().toUpperCase() === nationalId.toUpperCase()
    );
    return ok({ found: !!existing, farmer: existing || null });
  }

  if (pathname === "/users") return ok(db.users);

  // Dashboard stats
  if (pathname === "/stats") {
    const issued = db.vouchers.length;
    const redeemed = db.redemptions.length;
    const registered = db.farmers.length;
    const gs = groupStats();
    return ok({
      registeredFarmers: registered,
      vouchersIssued: issued,
      vouchersRedeemed: redeemed,
      redemptionRate: issued === 0 ? 0 : Math.round((redeemed / issued) * 100),
      totalGroups: gs.totalGroups,
      groupsByDistrict: gs.byDistrict,
      groupsByDistrictEpa: gs.byDistrictEpa,
    });
  }

  // Reports summary
  if (pathname === "/reports/summary") {
    const byDistrict = {};
    db.farmers.forEach((f) => {
      byDistrict[f.district] = (byDistrict[f.district] || 0) + 1;
    });
    const gs = groupStats();
    return ok({
      byDistrict,
      groups: db.groups,
      groupsByDistrict: gs.byDistrict,
      groupsByDistrictEpa: gs.byDistrictEpa,
      vouchers: db.vouchers,
      redemptions: db.redemptions,
      farmers: db.farmers.map((f) => ({
        ...f,
        allocationStatus: allocationStatusForFarmer(f.id),
      })),
    });
  }

  return fail(`Unknown GET ${path}`, 404);
}

export async function apiPost(path, body) {
  if (!USE_MOCK) return api.post(path, body);

  // Create group (with chairman + members)
  if (path === "/groups") {
    const group = {
      id: uid("G").replace("G-", "G"),
      createdAt: new Date().toISOString(),
      members: [],
      ...body,
    };

    const exists = db.groups.some(
      (g) => normalize(g.name) === normalize(group.name) && normalize(g.district) === normalize(group.district)
    );
    if (exists) return fail("A group with the same name in this district already exists.", 409);

    db.groups.unshift(group);
    return ok(group);
  }

  // Create farmer (with age + disabilityStatus)
  if (path === "/farmers") {
    const farmer = {
      id: uid("F"),
      createdAt: new Date().toISOString(),
      ...body,
    };

    if (
      db.farmers.some(
        (f) =>
          String(f.nationalId).trim().toUpperCase() ===
          String(farmer.nationalId).trim().toUpperCase()
      )
    ) {
      return fail("Farmer with this National ID already exists.", 409);
    }

    db.farmers.unshift(farmer);

    // attach to group members for convenience
    const g = db.groups.find((x) => x.id === farmer.groupId);
    if (g) {
      g.members = g.members || [];
      const memberExists = g.members.some(
        (m) =>
          String(m.nationalId).trim().toUpperCase() ===
          String(farmer.nationalId).trim().toUpperCase()
      );
      if (!memberExists) {
        g.members.unshift({
          fullName: farmer.fullName,
          nationalId: farmer.nationalId,
          phone: farmer.phone,
          age: farmer.age,
          disabilityStatus: farmer.disabilityStatus,
        });
      }
    }

    return ok({ ...farmer, allocationStatus: "NONE" });
  }

  // Voucher generation
  if (path === "/vouchers/generate") {
    const voucher = {
      id: uid("V"),
      code: uid("VC"),
      status: "GENERATED",
      createdAt: new Date().toISOString(),
      packageType: body.packageType,
      items: body.items || [],
    };
    db.vouchers.unshift(voucher);
    return ok(voucher);
  }

  // Assign generated voucher to farmer (via group search selection)
  if (path === "/vouchers/assign") {
    const { voucherId, farmerId, groupId } = body;
    const v = db.vouchers.find((x) => x.id === voucherId);
    if (!v) return fail("Voucher not found.", 404);
    if (v.status !== "GENERATED") return fail("Voucher already assigned or not generated.", 409);

    const f = db.farmers.find((x) => x.id === farmerId);
    if (!f) return fail("Farmer not found.", 404);
    if (groupId && f.groupId !== groupId) return fail("Farmer does not belong to selected group.", 409);

    v.status = "ISSUED";
    v.farmerId = farmerId;
    v.groupId = f.groupId;
    v.issuedAt = new Date().toISOString();
    return ok(v);
  }

  // Direct allocation (issue voucher to farmer)
  if (path === "/vouchers/allocate") {
    const { farmerId, packageType, items } = body;
    const farmer = db.farmers.find((f) => f.id === farmerId);
    if (!farmer) return fail("Farmer not found.", 404);

    const already = db.vouchers.some(
      (v) => v.farmerId === farmerId && v.packageType === packageType && v.status !== "CANCELLED"
    );
    if (already) return fail("This package has already been allocated to the farmer.", 409);

    const voucher = {
      id: uid("V"),
      farmerId,
      groupId: farmer.groupId,
      packageType,
      items: items || [],
      code: uid("VC"),
      status: "ISSUED",
      issuedAt: new Date().toISOString(),
    };
    db.vouchers.unshift(voucher);
    return ok(voucher);
  }

  return fail(`Unknown POST ${path}`, 404);
}