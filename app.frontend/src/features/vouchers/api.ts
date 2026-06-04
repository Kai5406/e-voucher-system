import { api } from "../../lib/api";
import type { VoucherRecord } from "./types";

export interface VoucherPayload {
  farmer_id: string;
  package_id: string;
}

export async function listVouchers(): Promise<VoucherRecord[]> {
  const { data } = await api.get<{ data: VoucherRecord[] }>("/v1/vouchers");
  return data.data;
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
