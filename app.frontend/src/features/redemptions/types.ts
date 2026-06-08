export type RedemptionChannel = "WEB" | "USSD" | "APP";

export interface RedemptionVoucherRef {
  id: string;
  voucher_code: string;
  package_type: "FERTILIZER" | "SEEDS" | "COMBO";
  status: "ISSUED" | "REDEEMED" | "CANCELLED" | "EXPIRED";
  farmer_id: string;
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

export interface RedemptionRecord {
  id: string;
  voucher_id: string;
  agro_dealer_id: string;
  redeemed_by_user_id: string | null;
  channel: RedemptionChannel;
  gps_lat: number | null;
  gps_lng: number | null;
  notes: string | null;
  redeemed_at: string;
  voucher?: RedemptionVoucherRef;
  agro_dealer?: RedemptionDealerRef;
  /** Authed user who recorded the redemption — the signatory on the receipt. */
  redeemed_by?: RedemptionUserRef | null;
  created_at: string;
  updated_at: string;
}
