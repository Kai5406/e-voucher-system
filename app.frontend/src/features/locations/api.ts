import { api } from "../../lib/api";
import type {
  DistrictWithRegion,
  EpaRecord,
  GvhRecord,
  RegionRecord,
  SectionRecord,
  TaRecord,
  VillageRecord,
} from "./types";

/**
 * Typed access to /api/v1/locations/*. Every parent-id query param is
 * validated server-side, so callers pass undefined to skip filtering.
 */
async function unwrap<T>(path: string, params?: Record<string, string>): Promise<T[]> {
  const { data } = await api.get<{ data: T[] }>(path, { params });
  return data.data;
}

export const listRegions = (): Promise<RegionRecord[]> => unwrap("/v1/locations/regions");

export const listDistrictsByRegion = (regionId?: string): Promise<DistrictWithRegion[]> =>
  unwrap("/v1/locations/districts", regionId ? { region_id: regionId } : undefined);

export const listEpasByDistrict = (districtId: string): Promise<EpaRecord[]> =>
  unwrap("/v1/locations/epas", { district_id: districtId });

export const listTasByDistrict = (districtId: string): Promise<TaRecord[]> =>
  unwrap("/v1/locations/tas", { district_id: districtId });

export const listGvhsByTa = (taId: string): Promise<GvhRecord[]> =>
  unwrap("/v1/locations/gvhs", { ta_id: taId });

export const listVillagesByGvh = (gvhId: string): Promise<VillageRecord[]> =>
  unwrap("/v1/locations/villages", { gvh_id: gvhId });

export const listSectionsByEpa = (epaId: string): Promise<SectionRecord[]> =>
  unwrap("/v1/locations/sections", { epa_id: epaId });

export const listSectionsForVillage = (villageId: string): Promise<SectionRecord[]> =>
  unwrap("/v1/locations/sections-for-village", { village_id: villageId });
