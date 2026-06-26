/**
 * Types for the rich redemption portal lookup + dashboard payloads.
 * Kept separate from the legacy `redemptions/types.ts` so the portal can
 * evolve without dragging the older list page along.
 */

export type LookupVoucherStatus = "ISSUED" | "REDEEMED" | "CANCELLED" | "EXPIRED";
export type LookupPackageType = "FERTILIZER" | "SEEDS" | "COMBO";
export type LookupValidationStatus = "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";

export interface LookupGroup {
  id: string;
  name: string;
  group_code: string;
  district: string;
  /** EPA name of the group (district-level extension area). */
  epa: string | null;
}

export interface LookupFarmer {
  id: string;
  full_name: string;
  farmer_code: string;
  phone: string;
  gender: "M" | "F";
  age: number;
  household_size: number;
  validation_status: LookupValidationStatus;
  group: LookupGroup | null;
  /** Farmer-level location chain (rendered on the slip alongside the group's). */
  village: string | null;
  section: string | null;
}

export interface LookupPackageItem {
  input_name: string;
  unit: string;
  quantity: number;
}

export interface LookupPackage {
  id: string;
  name: string;
  type: LookupPackageType;
  items: LookupPackageItem[];
}

export interface LookupSeason {
  id: string;
  name: string;
  year: number;
  is_active: boolean;
}

export interface LookupRedemption {
  redeemed_at: string | null;
  channel: "WEB" | "USSD" | "APP";
  dealer: { shop_name: string; shop_code: string; district: string } | null;
}

export interface LookupDealerMatch {
  dealer_district: string;
  farmer_district: string;
  matches: boolean;
}

export interface LookupGates {
  farmer_validated: boolean;
  voucher_active: boolean;
  season_active: boolean;
  not_expired: boolean;
}

export interface LookupResult {
  voucher_code: string;
  status: LookupVoucherStatus;
  voucher: {
    id: string;
    code: string;
    status: LookupVoucherStatus;
    package_type: LookupPackageType;
    issued_at: string | null;
    redeemed_at: string | null;
    expires_at: string | null;
  };
  farmer: LookupFarmer | null;
  package: LookupPackage | null;
  season: LookupSeason | null;
  redemption: LookupRedemption | null;
  dealer_match: LookupDealerMatch | null;
  gates: LookupGates;
  ready_to_redeem: boolean;
}

export interface DealerDashboard {
  dealer: {
    id: string;
    shop_name: string;
    shop_code: string;
    district: string;
    accreditation_status: string;
  } | null;
  /**
   * True when the authenticated user is a dealer-role user with no
   * AgroDealer row pointing at their `user_id`. The portal blocks the
   * scan flow in this state and renders a guidance card instead.
   */
  unlinked: boolean;
  today: {
    count: number;
    by_package_type: Partial<Record<LookupPackageType, number>>;
  };
  recent: {
    id: string;
    redeemed_at: string | null;
    voucher_code: string | null;
    package_type: LookupPackageType | null;
    farmer_name: string | null;
  }[];
}
