/**
 * Record shapes returned by /api/v1/admin-units/*. Each child record carries
 * its immediate parent (district, ta, etc.) plus, where useful, the
 * grand-parent so list cells can render the full chain without N+1 fetches.
 */

export interface RegionRecord {
  id: string;
  code: string;
  name: string;
  districts_count?: number;
  created_at: string;
  updated_at: string;
}

interface RegionSlim {
  id: string;
  code: string;
  name: string;
}

interface DistrictSlim {
  id: string;
  code: string;
  name: string;
}

export interface AdminDistrictRecord {
  id: string;
  region_id: string;
  region?: RegionSlim;
  code: string;
  vote_code: string | null;
  name: string;
  sort_order: number;
  epas_count?: number;
  tas_count?: number;
  created_at: string;
  updated_at: string;
}

export interface EpaRecord {
  id: string;
  district_id: string;
  district?: DistrictSlim;
  code: string;
  name: string;
  sections_count?: number;
  created_at: string;
  updated_at: string;
}

export interface TaRecord {
  id: string;
  district_id: string;
  district?: DistrictSlim;
  code: string;
  name: string;
  gvhs_count?: number;
  created_at: string;
  updated_at: string;
}

interface TaSlim {
  id: string;
  code: string;
  name: string;
  district?: { id: string | null; name: string | null } | null;
}

export interface GvhRecord {
  id: string;
  ta_id: string;
  traditional_authority?: TaSlim;
  code: string;
  name: string;
  villages_count?: number;
  created_at: string;
  updated_at: string;
}

interface GvhSlim {
  id: string;
  code: string;
  name: string;
  traditional_authority?: TaSlim | null;
}

interface SectionSlim {
  id: string;
  code: string;
  name: string;
}

export interface VillageRecord {
  id: string;
  gvh_id: string;
  group_village_head?: GvhSlim;
  code: string;
  name: string;
  sections_count?: number;
  sections?: SectionSlim[];
  created_at: string;
  updated_at: string;
}

interface EpaSlim {
  id: string;
  code: string;
  name: string;
  district?: { id: string | null; name: string | null } | null;
}

interface VillageSlim {
  id: string;
  code: string;
  name: string;
}

export interface SectionRecord {
  id: string;
  epa_id: string;
  extension_planning_area?: EpaSlim;
  code: string;
  name: string;
  villages_count?: number;
  villages?: VillageSlim[];
  created_at: string;
  updated_at: string;
}

export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}
