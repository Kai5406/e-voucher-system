export type VoucherStatus = "ISSUED" | "REDEEMED" | "CANCELLED" | "EXPIRED";
export type VoucherPackageType = "FERTILIZER" | "SEEDS" | "COMBO";

export interface VoucherRefs {
  farmer?: { id: string; full_name: string; farmer_code: string };
  group?: { id: string; name: string; group_code: string };
  package?: { id: string; name: string; type: VoucherPackageType };
  season?: { id: string; name: string; year: number };
}

export interface VoucherRecord extends VoucherRefs {
  id: string;
  voucher_code: string;
  qr_payload: string | null;
  season_id: string;
  package_id: string;
  package_type: VoucherPackageType;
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
