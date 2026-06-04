import { api } from "../../lib/api";
import type { SeasonRecord } from "./types";

export interface SeasonPayload {
  name: string;
  year: number;
  starts_at?: string | null;
  ends_at?: string | null;
  is_active?: boolean;
}

export async function listSeasons(): Promise<SeasonRecord[]> {
  const { data } = await api.get<{ data: SeasonRecord[] }>("/v1/seasons");
  return data.data;
}

export async function getSeason(id: string): Promise<SeasonRecord> {
  const { data } = await api.get<{ data: SeasonRecord }>(`/v1/seasons/${id}`);
  return data.data;
}

export async function createSeason(payload: SeasonPayload): Promise<SeasonRecord> {
  const { data } = await api.post<{ data: SeasonRecord }>("/v1/seasons", payload);
  return data.data;
}

export async function updateSeason(id: string, payload: SeasonPayload): Promise<SeasonRecord> {
  const { data } = await api.put<{ data: SeasonRecord }>(`/v1/seasons/${id}`, payload);
  return data.data;
}

export async function deleteSeason(id: string): Promise<void> {
  await api.delete(`/v1/seasons/${id}`);
}
