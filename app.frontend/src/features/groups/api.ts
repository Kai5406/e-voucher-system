import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { GroupRecord, GroupType } from "./types";
import type { SmsLanguage } from "../notifications/types";

export interface GroupPayload {
  name: string;
  /** Blank on create: the server makes one. Blank on edit: kept as it is. */
  group_code?: string;
  type: GroupType;
  language?: SmsLanguage;
  district_id: string;
  epa_id: string;
  status?: "ACTIVE" | "SUSPENDED";
}

export async function listGroups(): Promise<GroupRecord[]> {
  const { data } = await api.get<{ data: GroupRecord[] }>("/v1/groups", {
    params: { all: 1 },
  });
  return data.data;
}

/** The groups (FOs) in one district, and one EPA when given. For list filters. */
export async function listGroupsIn(place: { district_id: string; epa_id?: string }): Promise<GroupRecord[]> {
  const { data } = await api.get<{ data: GroupRecord[] }>("/v1/groups", {
    params: { all: 1, sort: "name", ...place },
  });
  return data.data;
}

export interface GroupPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  type?: string;
  district_id?: string;
  epa_id?: string;
  status?: string;
  validation_status?: string;
  sort?: string;
}

export interface GroupPage {
  data: GroupRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function exportGroupsCsv(
  params: Omit<GroupPageParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/groups/export", `groups-${todayStamp()}.csv`, params);
}

export async function pageGroups(params: GroupPageParams = {}): Promise<GroupPage> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<GroupPage>("/v1/groups", { params: cleaned });
  return data;
}

export async function getGroup(id: string): Promise<GroupRecord> {
  const { data } = await api.get<{ data: GroupRecord }>(`/v1/groups/${id}`);
  return data.data;
}

export async function createGroup(payload: GroupPayload): Promise<GroupRecord> {
  const { data } = await api.post<{ data: GroupRecord }>("/v1/groups", payload);
  return data.data;
}

export async function updateGroup(id: string, payload: GroupPayload): Promise<GroupRecord> {
  const { data } = await api.put<{ data: GroupRecord }>(`/v1/groups/${id}`, payload);
  return data.data;
}

export async function deleteGroup(id: string): Promise<void> {
  await api.delete(`/v1/groups/${id}`);
}

/** Officer action: PENDING → VALIDATED. One-way. */
export async function validateGroup(id: string, note?: string): Promise<GroupRecord> {
  const { data } = await api.post<{ data: GroupRecord }>(`/v1/groups/${id}/validate`, {
    note: note ?? null,
  });
  return data.data;
}
