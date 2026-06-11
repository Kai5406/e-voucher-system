import { api } from "../../lib/api";
import type {
  AdminDistrictRecord,
  EpaRecord,
  GvhRecord,
  Paginated,
  RegionRecord,
  SectionRecord,
  TaRecord,
  VillageRecord,
} from "./types";

/**
 * Shared paginated GET — every list page uses the same shape. Empty
 * params are stripped so they don't end up as `?district_id=` blanks.
 */
async function pageList<T>(path: string, params: object = {}): Promise<Paginated<T>> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params as Record<string, unknown>).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<Paginated<T>>(path, { params: cleaned });
  return data;
}

async function getOne<T>(path: string): Promise<T> {
  const { data } = await api.get<{ data: T }>(path);
  return data.data;
}

async function createOne<T>(path: string, payload: object): Promise<T> {
  const { data } = await api.post<{ data: T }>(path, payload);
  return data.data;
}

async function updateOne<T>(path: string, payload: object): Promise<T> {
  const { data } = await api.put<{ data: T }>(path, payload);
  return data.data;
}

async function deleteOne(path: string): Promise<void> {
  await api.delete(path);
}

// ── Regions ────────────────────────────────────────────────────────────
export interface RegionPayload { code: string; name: string }
export interface RegionListParams { page?: number; per_page?: number; search?: string }
export const pageRegions = (p: RegionListParams = {}) => pageList<RegionRecord>("/v1/admin-units/regions", p);
export const listAllRegions = async (): Promise<RegionRecord[]> => {
  const { data } = await api.get<{ data: RegionRecord[] }>("/v1/admin-units/regions", { params: { all: 1 } });
  return data.data;
};
export const getRegion = (id: string) => getOne<RegionRecord>(`/v1/admin-units/regions/${id}`);
export const createRegion = (p: RegionPayload) => createOne<RegionRecord>("/v1/admin-units/regions", p);
export const updateRegion = (id: string, p: RegionPayload) => updateOne<RegionRecord>(`/v1/admin-units/regions/${id}`, p);
export const deleteRegion = (id: string) => deleteOne(`/v1/admin-units/regions/${id}`);

// ── Districts (admin) ─────────────────────────────────────────────────
export interface AdminDistrictPayload {
  region_id: string;
  code: string;
  vote_code?: string | null;
  name: string;
  sort_order?: number | null;
}
export interface AdminDistrictListParams {
  page?: number;
  per_page?: number;
  search?: string;
  region_id?: string;
}
export const pageAdminDistricts = (p: AdminDistrictListParams = {}) =>
  pageList<AdminDistrictRecord>("/v1/admin-units/districts", p);
export const listAllAdminDistricts = async (regionId?: string): Promise<AdminDistrictRecord[]> => {
  const { data } = await api.get<{ data: AdminDistrictRecord[] }>("/v1/admin-units/districts", {
    params: { all: 1, ...(regionId ? { region_id: regionId } : {}) },
  });
  return data.data;
};
export const getAdminDistrict = (id: string) => getOne<AdminDistrictRecord>(`/v1/admin-units/districts/${id}`);
export const createAdminDistrict = (p: AdminDistrictPayload) =>
  createOne<AdminDistrictRecord>("/v1/admin-units/districts", p);
export const updateAdminDistrict = (id: string, p: AdminDistrictPayload) =>
  updateOne<AdminDistrictRecord>(`/v1/admin-units/districts/${id}`, p);
export const deleteAdminDistrict = (id: string) => deleteOne(`/v1/admin-units/districts/${id}`);

// ── EPAs ──────────────────────────────────────────────────────────────
export interface EpaPayload { district_id: string; code: string; name: string }
export interface EpaListParams { page?: number; per_page?: number; search?: string; district_id?: string }
export const pageEpas = (p: EpaListParams = {}) => pageList<EpaRecord>("/v1/admin-units/epas", p);
export const listAllEpas = async (districtId?: string): Promise<EpaRecord[]> => {
  const { data } = await api.get<{ data: EpaRecord[] }>("/v1/admin-units/epas", {
    params: { all: 1, ...(districtId ? { district_id: districtId } : {}) },
  });
  return data.data;
};
export const getEpa = (id: string) => getOne<EpaRecord>(`/v1/admin-units/epas/${id}`);
export const createEpa = (p: EpaPayload) => createOne<EpaRecord>("/v1/admin-units/epas", p);
export const updateEpa = (id: string, p: EpaPayload) => updateOne<EpaRecord>(`/v1/admin-units/epas/${id}`, p);
export const deleteEpa = (id: string) => deleteOne(`/v1/admin-units/epas/${id}`);

// ── Traditional Authorities ───────────────────────────────────────────
export interface TaPayload { district_id: string; code: string; name: string }
export interface TaListParams { page?: number; per_page?: number; search?: string; district_id?: string }
export const pageTas = (p: TaListParams = {}) => pageList<TaRecord>("/v1/admin-units/tas", p);
export const listAllTas = async (districtId?: string): Promise<TaRecord[]> => {
  const { data } = await api.get<{ data: TaRecord[] }>("/v1/admin-units/tas", {
    params: { all: 1, ...(districtId ? { district_id: districtId } : {}) },
  });
  return data.data;
};
export const getTa = (id: string) => getOne<TaRecord>(`/v1/admin-units/tas/${id}`);
export const createTa = (p: TaPayload) => createOne<TaRecord>("/v1/admin-units/tas", p);
export const updateTa = (id: string, p: TaPayload) => updateOne<TaRecord>(`/v1/admin-units/tas/${id}`, p);
export const deleteTa = (id: string) => deleteOne(`/v1/admin-units/tas/${id}`);

// ── Group Village Heads ───────────────────────────────────────────────
export interface GvhPayload { ta_id: string; code: string; name: string }
export interface GvhListParams {
  page?: number;
  per_page?: number;
  search?: string;
  ta_id?: string;
  district_id?: string;
}
export const pageGvhs = (p: GvhListParams = {}) => pageList<GvhRecord>("/v1/admin-units/gvhs", p);
export const listAllGvhs = async (taId?: string): Promise<GvhRecord[]> => {
  const { data } = await api.get<{ data: GvhRecord[] }>("/v1/admin-units/gvhs", {
    params: { all: 1, ...(taId ? { ta_id: taId } : {}) },
  });
  return data.data;
};
export const getGvh = (id: string) => getOne<GvhRecord>(`/v1/admin-units/gvhs/${id}`);
export const createGvh = (p: GvhPayload) => createOne<GvhRecord>("/v1/admin-units/gvhs", p);
export const updateGvh = (id: string, p: GvhPayload) => updateOne<GvhRecord>(`/v1/admin-units/gvhs/${id}`, p);
export const deleteGvh = (id: string) => deleteOne(`/v1/admin-units/gvhs/${id}`);

// ── Villages ──────────────────────────────────────────────────────────
export interface VillagePayload {
  gvh_id: string;
  code: string;
  name: string;
  section_ids?: string[];
}
export interface VillageListParams {
  page?: number;
  per_page?: number;
  search?: string;
  gvh_id?: string;
  ta_id?: string;
  district_id?: string;
}
export const pageVillages = (p: VillageListParams = {}) => pageList<VillageRecord>("/v1/admin-units/villages", p);
export const getVillage = (id: string) => getOne<VillageRecord>(`/v1/admin-units/villages/${id}`);
export const createVillage = (p: VillagePayload) => createOne<VillageRecord>("/v1/admin-units/villages", p);
export const updateVillage = (id: string, p: VillagePayload) =>
  updateOne<VillageRecord>(`/v1/admin-units/villages/${id}`, p);
export const deleteVillage = (id: string) => deleteOne(`/v1/admin-units/villages/${id}`);

// ── Sections ──────────────────────────────────────────────────────────
export interface SectionPayload {
  epa_id: string;
  code: string;
  name: string;
  village_ids?: string[];
}
export interface SectionListParams {
  page?: number;
  per_page?: number;
  search?: string;
  epa_id?: string;
  district_id?: string;
}
export const pageSections = (p: SectionListParams = {}) => pageList<SectionRecord>("/v1/admin-units/sections", p);
export const listAllSections = async (epaId?: string): Promise<SectionRecord[]> => {
  const { data } = await api.get<{ data: SectionRecord[] }>("/v1/admin-units/sections", {
    params: { all: 1, ...(epaId ? { epa_id: epaId } : {}) },
  });
  return data.data;
};
export const getSection = (id: string) => getOne<SectionRecord>(`/v1/admin-units/sections/${id}`);
export const createSection = (p: SectionPayload) => createOne<SectionRecord>("/v1/admin-units/sections", p);
export const updateSection = (id: string, p: SectionPayload) =>
  updateOne<SectionRecord>(`/v1/admin-units/sections/${id}`, p);
export const deleteSection = (id: string) => deleteOne(`/v1/admin-units/sections/${id}`);
