import { api } from "../../lib/api";
import type { AgroDealerRecord } from "./types";

export interface DealerPayload {
  shop_name: string;
  owner_name: string;
  district: string;
  epa: string;
  section?: string | null;
  device_type: "SMARTPHONE" | "USSD";
  accreditation_status?: "PENDING" | "ACCREDITED" | "REVOKED";
  user_id?: string | null;
}

export async function listDealers(): Promise<AgroDealerRecord[]> {
  const { data } = await api.get<{ data: AgroDealerRecord[] }>("/v1/agro-dealers");
  return data.data;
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
