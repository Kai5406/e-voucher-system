import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { GroupAllocationReport, VoucherRecord } from "./types";

export interface VoucherPayload {
  farmer_id: string;
  package_id: string;
}

export interface GroupVoucherPayload {
  group_id: string;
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
  /** One beneficiary's vouchers. */
  farmer_id?: string;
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

/**
 * Issue one package to every eligible member of a group. Answers 200 with a
 * report even when nothing was issued — an ineligible member is skipped and
 * named rather than failing the run.
 */
export async function allocateGroupVouchers(
  payload: GroupVoucherPayload,
): Promise<GroupAllocationReport> {
  const { data } = await api.post<{ data: GroupAllocationReport }>("/v1/vouchers/bulk", payload);
  return data.data;
}

/** Send the member a new PIN. The old one stops working at once. */
export async function resetVoucherPin(id: string): Promise<string> {
  const { data } = await api.post<{ message: string }>(`/v1/vouchers/${id}/pin`);
  return data.message;
}

export async function cancelVoucher(id: string): Promise<VoucherRecord> {
  const { data } = await api.post<{ data: VoucherRecord }>(`/v1/vouchers/${id}/cancel`);
  return data.data;
}

export async function deleteVoucher(id: string): Promise<void> {
  await api.delete(`/v1/vouchers/${id}`);
}
