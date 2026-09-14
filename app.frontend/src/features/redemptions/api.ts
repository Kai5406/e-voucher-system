import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { HandOverResult, RedemptionRecord } from "./types";
import type { VoucherRecord } from "../vouchers/types";

export interface RedemptionPayload {
  voucher_id: string;
  /** Package item ids to hand over now. Omitted = everything still outstanding. */
  items?: string[];
  collected_by?: "FARMER" | "GROUP_LEADER";
  collected_by_farmer_id?: string;
  agro_dealer_id?: string;
  channel?: "WEB" | "USSD" | "APP";
  notes?: string;
  gps_lat?: number;
  gps_lng?: number;
}

export async function listRedemptions(): Promise<RedemptionRecord[]> {
  const { data } = await api.get<{ data: RedemptionRecord[] }>("/v1/redemptions", {
    params: { all: 1 },
  });
  return data.data;
}

export interface RedemptionPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  channel?: string;
  agro_dealer_id?: string;
  sort?: string;
}

export interface RedemptionPage {
  data: RedemptionRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function exportRedemptionsCsv(
  params: Omit<RedemptionPageParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/redemptions/export", `redemptions-${todayStamp()}.csv`, params);
}

export async function pageRedemptions(params: RedemptionPageParams = {}): Promise<RedemptionPage> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<RedemptionPage>("/v1/redemptions", { params: cleaned });
  return data;
}

export async function lookupVoucher(code: string): Promise<VoucherRecord> {
  const { data } = await api.get<{ data: VoucherRecord }>("/v1/vouchers/lookup", {
    params: { code },
  });
  return data.data;
}

export async function redeemVoucher(payload: RedemptionPayload): Promise<HandOverResult> {
  const { data } = await api.post<{ data: HandOverResult }>("/v1/redemptions", payload);
  return data.data;
}
