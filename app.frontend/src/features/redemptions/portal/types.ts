/**
 * Types for the rich redemption portal lookup + dashboard payloads.
 * Kept separate from the legacy `redemptions/types.ts` so the portal can
 * evolve without dragging the older list page along.
 */

export type LookupVoucherStatus = "ISSUED" | "PARTIALLY_REDEEMED" | "REDEEMED" | "CANCELLED" | "EXPIRED";
export type LookupPackageType = "FERTILIZER" | "SEEDS" | "PESTICIDES" | "COMBO";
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
  id: string;
  input_name: string;
  unit: string;
  quantity: number;
  /** Already handed over on an earlier visit. */
  collected: boolean;
  collected_at: string | null;
  collected_at_shop: string | null;
  collected_by: CollectedBy | null;
  collector: { full_name: string; office_role: string | null } | null;
}

export interface LookupPackage {
  id: string;
  name: string;
  type: LookupPackageType;
  /** Off: the whole package in one visit. On: any subset of what is outstanding. */
  allows_partial_redemption: boolean;
  items: LookupPackageItem[];
  outstanding_count: number;
}

/** An office bearer of the farmer's group who may collect on their behalf. */
export interface LookupGroupLeader {
  id: string;
  full_name: string;
  farmer_code: string;
  office_role: "CHAIRPERSON" | "SECRETARY" | "TREASURER";
  national_id: string;
}

export type CollectedBy = "FARMER" | "GROUP_LEADER";

/** How the person at the counter was proved. Mirrors `App\Enums\VerificationMethod`. */
export type VerificationMethod = "FINGERPRINT" | "NATIONAL_ID" | "OVERRIDE";

/** How much proof the programme demands. Mirrors `App\Enums\VerificationPolicy`. */
export type VerificationPolicy = "SECOND_FACTOR" | "BIOMETRIC";

export interface VerificationMethodOption {
  value: VerificationMethod;
  label: string;
  description: string;
}

/**
 * What the counter must prove before it can hand anything over, and what this
 * beneficiary can actually offer.
 *
 * The second half is the useful part. A policy of "fingerprint only" is no
 * help to a dealer who cannot tell whether the person in front of them was
 * ever enrolled, and finding that out at Confirm-time means a queue waiting
 * while somebody telephones an officer.
 */
export interface LookupVerification {
  policy: VerificationPolicy;
  policy_label: string;
  policy_description: string;
  accepted_methods: VerificationMethodOption[];
  /** Finger positions on file. Never a template — that is a separate endpoint. */
  beneficiary_fingers: string[];
  beneficiary_enrolled: boolean;
  /** Keyed by group-leader farmer id: when a leader collects, the LEADER is who must be proved. */
  leader_fingers: Record<string, string[]>;
}

/** How one hand-over's collector was proved, as a history line shows it. */
export interface RedemptionVerification {
  method: VerificationMethod | null;
  summary: string;
  overridden: boolean;
}

export interface LookupSeason {
  id: string;
  name: string;
  year: number;
  is_active: boolean;
}

/** One input handed over — one transaction. */
export interface LookupRedemption {
  id: string;
  package_item_id: string;
  input_name: string;
  unit: string;
  quantity: number;
  redeemed_at: string | null;
  channel: "WEB" | "USSD" | "APP";
  completes_voucher: boolean;
  collected_by: CollectedBy;
  collector: { id: string; full_name: string; office_role: string | null } | null;
  dealer: { shop_name: string; shop_code: string; district: string } | null;
  /** A null method means this hand-over predates the rule — never a tick. */
  verification: RedemptionVerification;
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
  /** The most recent transaction. */
  redemption: LookupRedemption | null;
  /** Every input handed over, oldest first — one entry per input. */
  redemptions: LookupRedemption[];
  group_leaders: LookupGroupLeader[];
  dealer_match: LookupDealerMatch | null;
  verification: LookupVerification;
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
  /**
   * True for someone allowed to work for any shop and linked to none (the
   * system admin): they pick the shop on the portal. Older servers omit it.
   */
  picks_shop?: boolean;
  today: {
    /** Inputs handed over today — one per transaction. */
    count: number;
    /** Distinct vouchers served today. */
    vouchers: number;
    by_package_type: Partial<Record<LookupPackageType, number>>;
  };
  recent: {
    id: string;
    redeemed_at: string | null;
    voucher_code: string | null;
    package_type: LookupPackageType | null;
    farmer_name: string | null;
    /** "NPK 50kg" */
    input: string;
    completes_voucher: boolean;
  }[];
}
