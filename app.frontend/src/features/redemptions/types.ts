export type RedemptionChannel = "WEB" | "USSD" | "APP";

export interface RedemptionVoucherRef {
  id: string;
  voucher_code: string;
  package_type: "FERTILIZER" | "SEEDS" | "PESTICIDES" | "COMBO";
  status: "ISSUED" | "PARTIALLY_REDEEMED" | "REDEEMED" | "CANCELLED" | "EXPIRED";
  farmer_id: string;
}

export interface RedemptionCollectorRef {
  id: string;
  full_name: string;
  farmer_code: string | null;
  office_role: "CHAIRPERSON" | "SECRETARY" | "TREASURER" | null;
}

export interface RedemptionDealerRef {
  id: string;
  shop_code: string;
  shop_name: string;
}

export interface RedemptionUserRef {
  id: string;
  name: string;
  email: string;
}

/**
 * One input handed over — the unit of redemption. A voucher collected in full
 * has as many of these as its package has items, however many visits it took.
 */
export interface RedemptionRecord {
  id: string;
  voucher_id: string;
  package_item_id: string;
  /** Snapshot of the input as it was when collected. */
  input_name: string;
  unit: string;
  quantity: number;
  /** "NPK 50kg" — as the server prints it on slips and texts. */
  label: string;
  agro_dealer_id: string;
  redeemed_by_user_id: string | null;
  channel: RedemptionChannel;
  gps_lat: number | null;
  gps_lng: number | null;
  notes: string | null;
  redeemed_at: string;
  collected_by: "FARMER" | "GROUP_LEADER";
  collected_by_farmer_id: string | null;
  /** True on the one row that handed over the last outstanding input. */
  completes_voucher: boolean;
  /** Shared by every row written in the same request. */
  client_reference: string | null;
  collector?: RedemptionCollectorRef | null;
  voucher?: RedemptionVoucherRef & {
    farmer?: {
      id: string;
      full_name: string;
      farmer_code: string | null;
      group?: { id: string; name: string; district: string | null; epa: string | null } | null;
    } | null;
  };
  agro_dealer?: RedemptionDealerRef;
  /** Authed user who recorded the redemption — the signatory on the receipt. */
  redeemed_by?: RedemptionUserRef | null;
  created_at: string;
  updated_at: string;
}

/** An input still owed on a voucher after a hand-over. */
export interface RemainingItem {
  package_item_id: string;
  input_name: string;
  unit: string;
  quantity: number;
}

/**
 * The answer to a hand-over: every transaction the request wrote (one per
 * input), the voucher as it now stands, and what the farmer is still owed.
 */
export interface HandOverResult {
  voucher: RedemptionVoucherRef & { redeemed_at: string | null };
  redemptions: RedemptionRecord[];
  remaining: RemainingItem[];
  completes_voucher: boolean;
  /** The request had been answered before; these are the original rows. */
  replayed: boolean;
  collected_by: "FARMER" | "GROUP_LEADER";
  collector: RedemptionCollectorRef | null;
  client_reference: string | null;
  redeemed_at: string | null;
  agro_dealer: RedemptionDealerRef | null;
  redeemed_by: RedemptionUserRef | null;
}
