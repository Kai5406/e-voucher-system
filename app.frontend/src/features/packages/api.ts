import { api } from "../../lib/api";
import type { PackageAxis, PackageRecord, PackageType } from "./types";

export interface PackagePayload {
  season_id: string;
  name: string;
  type: PackageType;
  /** Combo only: the axes it covers. Ignored for a single type. */
  covers?: PackageAxis[];
  is_active?: boolean;
  allows_partial_redemption?: boolean;
  items: Array<{ input_name: string; unit: string; quantity: number; order?: number }>;
}

export async function listPackages(): Promise<PackageRecord[]> {
  const { data } = await api.get<{ data: PackageRecord[] }>("/v1/packages");
  return data.data;
}

export async function getPackage(id: string): Promise<PackageRecord> {
  const { data } = await api.get<{ data: PackageRecord }>(`/v1/packages/${id}`);
  return data.data;
}

export async function createPackage(payload: PackagePayload): Promise<PackageRecord> {
  const { data } = await api.post<{ data: PackageRecord }>("/v1/packages", payload);
  return data.data;
}

export async function updatePackage(id: string, payload: PackagePayload): Promise<PackageRecord> {
  const { data } = await api.put<{ data: PackageRecord }>(`/v1/packages/${id}`, payload);
  return data.data;
}

export async function deletePackage(id: string): Promise<void> {
  await api.delete(`/v1/packages/${id}`);
}
