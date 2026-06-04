import { api } from "../../lib/api";
import type { RedemptionRecord } from "./types";
import type { VoucherRecord } from "../vouchers/types";

export interface RedemptionPayload {
  voucher_id: string;
  agro_dealer_id?: string;
  channel?: "WEB" | "USSD" | "APP";
  notes?: string;
  gps_lat?: number;
  gps_lng?: number;
}

export async function listRedemptions(): Promise<RedemptionRecord[]> {
  const { data } = await api.get<{ data: RedemptionRecord[] }>("/v1/redemptions");
  return data.data;
}

export async function lookupVoucher(code: string): Promise<VoucherRecord> {
  const { data } = await api.get<{ data: VoucherRecord }>("/v1/vouchers/lookup", {
    params: { code },
  });
  return data.data;
}

export async function redeemVoucher(payload: RedemptionPayload): Promise<RedemptionRecord> {
  const { data } = await api.post<{ data: RedemptionRecord }>("/v1/redemptions", payload);
  return data.data;
}
