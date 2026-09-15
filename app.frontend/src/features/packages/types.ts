/** An entitlement: a farmer may hold one live voucher per axis per season. */
export type PackageAxis = "FERTILIZER" | "SEEDS" | "PESTICIDES";

/** A package covers one axis (its type) or two or three at once (a combo). */
export type PackageType = PackageAxis | "COMBO";

export const PACKAGE_AXES: PackageAxis[] = ["FERTILIZER", "SEEDS", "PESTICIDES"];

/** The one place a package type gets a name. Add a type here, not in a page. */
export const PACKAGE_TYPE_LABELS: Record<PackageType, string> = {
  FERTILIZER: "Fertilizer",
  SEEDS: "Seeds",
  PESTICIDES: "Pesticides",
  COMBO: "Combo",
};

export type PackageTypeTone = "success" | "warning" | "error" | "primary";

/** Chip colour per type, everywhere a type is shown. */
export const PACKAGE_TYPE_TONES: Record<PackageType, PackageTypeTone> = {
  FERTILIZER: "success",
  SEEDS: "warning",
  PESTICIDES: "error",
  COMBO: "primary",
};

/** "Fertilizer + Seeds" — what a combo covers, for a chip or a cell. */
export function describeCovers(covers: PackageAxis[] | undefined): string {
  return (covers ?? []).map((axis) => PACKAGE_TYPE_LABELS[axis]).join(" + ");
}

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
  /** The entitlement axes this package fills — one for a single type, the chosen set for a combo. */
  covers: PackageAxis[];
  is_active: boolean;
  allows_partial_redemption: boolean;
  /** True once a voucher has been issued against it — the inputs are then frozen. */
  has_vouchers?: boolean;
  items?: PackageItemRecord[];
  created_at: string;
  updated_at: string;
}
