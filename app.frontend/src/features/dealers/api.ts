import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { AgroDealerRecord } from "./types";

export interface DealerPayload {
  shop_name: string;
  owner_name: string;
  district_id: string;
  epa_id: string;
  device_type: "SMARTPHONE" | "USSD";
  accreditation_status?: "PENDING" | "ACCREDITED" | "REVOKED";
  user_id?: string | null;
  supplier_ids?: string[];
  gps_lat?: number | null;
  gps_lng?: number | null;
}

/** "" → null, otherwise the number — what the API wants for an optional coordinate. */
export function coordinateOrNull(value: string): number | null {
  const trimmed = value.trim();
  return trimmed === "" ? null : Number(trimmed);
}

export async function listDealers(): Promise<AgroDealerRecord[]> {
  const { data } = await api.get<{ data: AgroDealerRecord[] }>("/v1/agro-dealers", {
    params: { all: 1 },
  });
  return data.data;
}

export interface DealerPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  accreditation_status?: string;
  device_type?: string;
  district?: string;
  sort?: string;
}

export interface DealerPage {
  data: AgroDealerRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function exportDealersCsv(
  params: Omit<DealerPageParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/agro-dealers/export", `selling-points-${todayStamp()}.csv`, params);
}

export async function pageDealers(params: DealerPageParams = {}): Promise<DealerPage> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<DealerPage>("/v1/agro-dealers", { params: cleaned });
  return data;
}

export async function getDealer(id: string): Promise<AgroDealerRecord> {
  const { data } = await api.get<{ data: AgroDealerRecord }>(`/v1/agro-dealers/${id}`);
  return data.data;
}

export async function createDealer(payload: DealerPayload): Promise<AgroDealerRecord> {
  const { data } = await api.post<{ data: AgroDealerRecord }>("/v1/agro-dealers", payload);
  return data.data;
}

export async function updateDealer(id: string, payload: DealerPayload): Promise<AgroDealerRecord> {
  const { data } = await api.put<{ data: AgroDealerRecord }>(`/v1/agro-dealers/${id}`, payload);
  return data.data;
}

export async function deleteDealer(id: string): Promise<void> {
  await api.delete(`/v1/agro-dealers/${id}`);
}
