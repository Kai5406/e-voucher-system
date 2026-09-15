export type VoucherStatus = "ISSUED" | "PARTIALLY_REDEEMED" | "REDEEMED" | "CANCELLED" | "EXPIRED";
import type { PackageAxis, PackageType } from "../packages/types";

export type VoucherPackageType = PackageType;

export interface VoucherRefs {
  farmer?: { id: string; full_name: string; farmer_code: string };
  group?: { id: string; name: string; group_code: string };
  package?: { id: string; name: string; type: VoucherPackageType };
  season?: { id: string; name: string; year: number };
}

/** One input handed over against the voucher — one transaction. */
export interface VoucherCollection {
  id: string;
  package_item_id: string;
  input_name: string;
  unit: string;
  quantity: number;
  redeemed_at: string | null;
  completes_voucher: boolean;
  collected_by: "FARMER" | "GROUP_LEADER";
  collector: { full_name: string; office_role: string | null } | null;
  dealer: { shop_name: string; shop_code: string } | null;
}

export interface VoucherRecord extends VoucherRefs {
  id: string;
  /** Every input handed over, oldest first — one per input. Present on the show endpoint only. */
  redemptions?: VoucherCollection[];
  voucher_code: string;
  qr_payload: string | null;
  season_id: string;
  package_id: string;
  package_type: VoucherPackageType;
  /** The entitlement axes this voucher occupies. */
  covers?: PackageAxis[];
  farmer_id: string;
  group_id: string;
  status: VoucherStatus;
  issued_at: string | null;
  redeemed_at: string | null;
  expires_at: string | null;
  allocated_by_id: string | null;
  created_at: string;
  updated_at: string;
}

export interface GroupAllocationSkip {
  farmer_id: string;
  farmer_name: string;
  farmer_code: string;
  reason: string;
}

/**
 * Outcome of issuing one package across a whole group. Partial by design: an
 * ineligible member is reported rather than failing the run, so the officer can
 * clear the reasons and run it again — the second run skips everyone already
 * served.
 */
export interface GroupAllocationReport {
  group: { id: string; name: string; group_code: string };
  package: { id: string; name: string; type: VoucherPackageType };
  members: number;
  issued: number;
  skipped: number;
  vouchers: VoucherRecord[];
  skipped_details: GroupAllocationSkip[];
}
