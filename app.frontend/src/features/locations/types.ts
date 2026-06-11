/**
 * Shared types for the admin-unit cascade. Mirrors the backend's
 * read-only /api/v1/locations/* endpoints.
 */

export interface RegionRecord {
  id: string;
  code: string;
  name: string;
}

export interface DistrictWithRegion {
  id: string;
  region_id: string | null;
  code: string;
  vote_code: string;
  name: string;
}

export interface EpaRecord {
  id: string;
  district_id: string;
  code: string;
  name: string;
}

export interface TaRecord {
  id: string;
  district_id: string;
  code: string;
  name: string;
}

export interface GvhRecord {
  id: string;
  ta_id: string;
  code: string;
  name: string;
}

export interface VillageRecord {
  id: string;
  gvh_id: string;
  code: string;
  name: string;
}

export interface SectionRecord {
  id: string;
  epa_id: string;
  code: string;
  name: string;
}
