import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { VoucherRecord } from "./types";

export interface VoucherPayload {
  farmer_id: string;
  package_id: string;
}

export async function listVouchers(): Promise<VoucherRecord[]> {
  const { data } = await api.get<{ data: VoucherRecord[] }>("/v1/vouchers", {
    params: { all: 1 },
  });
  return data.data;
}

export interface VoucherPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  status?: string;
  package_type?: string;
  season_id?: string;
  sort?: string;
}

export interface VoucherPage {
  data: VoucherRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function exportVouchersCsv(
  params: Omit<VoucherPageParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/vouchers/export", `vouchers-${todayStamp()}.csv`, params);
}

export async function pageVouchers(params: VoucherPageParams = {}): Promise<VoucherPage> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<VoucherPage>("/v1/vouchers", { params: cleaned });
  return data;
}

export async function getVoucher(id: string): Promise<VoucherRecord> {
  const { data } = await api.get<{ data: VoucherRecord }>(`/v1/vouchers/${id}`);
  return data.data;
}

export async function createVoucher(payload: VoucherPayload): Promise<VoucherRecord> {
  const { data } = await api.post<{ data: VoucherRecord }>("/v1/vouchers", payload);
  return data.data;
}

export async function cancelVoucher(id: string): Promise<VoucherRecord> {
  const { data } = await api.post<{ data: VoucherRecord }>(`/v1/vouchers/${id}/cancel`);
  return data.data;
}

export async function deleteVoucher(id: string): Promise<void> {
  await api.delete(`/v1/vouchers/${id}`);
}
