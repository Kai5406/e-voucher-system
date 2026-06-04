import { api } from "../../lib/api";
import type { GroupRecord } from "./types";

export interface GroupPayload {
  name: string;
  type: "CLUB" | "COOP";
  district: string;
  epa: string;
  section?: string | null;
  leader_name: string;
  leader_national_id: string;
  leader_phone: string;
  status?: "ACTIVE" | "SUSPENDED";
}

export async function listGroups(): Promise<GroupRecord[]> {
  const { data } = await api.get<{ data: GroupRecord[] }>("/v1/groups");
  return data.data;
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
