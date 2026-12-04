import { api } from "../../lib/api";
import type { SupplierRecord } from "./types";

export interface SupplierPayload {
  code: string;
  name: string;
  is_active: boolean;
  selling_point_ids: string[];
}

export async function listSuppliers(): Promise<SupplierRecord[]> {
  const { data } = await api.get<{ data: SupplierRecord[] }>("/v1/suppliers", { params: { all: 1 } });
  return data.data;
}

export async function getSupplier(id: string): Promise<SupplierRecord> {
  const { data } = await api.get<{ data: SupplierRecord }>(`/v1/suppliers/${id}`);
  return data.data;
}

export async function createSupplier(payload: SupplierPayload): Promise<SupplierRecord> {
  const { data } = await api.post<{ data: SupplierRecord }>("/v1/suppliers", payload);
  return data.data;
}

export async function updateSupplier(id: string, payload: SupplierPayload): Promise<SupplierRecord> {
  const { data } = await api.put<{ data: SupplierRecord }>(`/v1/suppliers/${id}`, payload);
  return data.data;
}

export async function deleteSupplier(id: string): Promise<void> {
  await api.delete(`/v1/suppliers/${id}`);
}
