export type PackageType = "FERTILIZER" | "SEEDS" | "COMBO";

export interface PackageItemRecord {
  id?: string;
  input_name: string;
  unit: string;
  quantity: number;
  order: number;
}

export interface PackageSeasonRef {
  id: string;
  name: string;
  year: number;
}

export interface PackageRecord {
  id: string;
  season_id: string;
  season?: PackageSeasonRef;
  name: string;
  type: PackageType;
  is_active: boolean;
  items?: PackageItemRecord[];
  created_at: string;
  updated_at: string;
}
