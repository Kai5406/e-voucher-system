import { api } from "../../lib/api";
import type { UserRecord } from "./types";

export interface UserPayload {
  name: string;
  email: string;
  roles: string[];
  password?: string;
}

export async function listUsers(): Promise<UserRecord[]> {
  const { data } = await api.get<{ data: UserRecord[] }>("/v1/users", {
    params: { all: 1 },
  });
  return data.data;
}

export interface UserPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  role?: string;
  sort?: string;
}

export interface UserPage {
  data: UserRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function pageUsers(params: UserPageParams = {}): Promise<UserPage> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<UserPage>("/v1/users", { params: cleaned });
  return data;
}

export async function getUser(id: string): Promise<UserRecord> {
  const { data } = await api.get<{ data: UserRecord }>(`/v1/users/${id}`);
  return data.data;
}

export async function createUser(payload: UserPayload): Promise<UserRecord> {
  const { data } = await api.post<{ data: UserRecord }>("/v1/users", payload);
  return data.data;
}

export async function updateUser(id: string, payload: UserPayload): Promise<UserRecord> {
  const { data } = await api.put<{ data: UserRecord }>(`/v1/users/${id}`, payload);
  return data.data;
}

export async function deleteUser(id: string): Promise<void> {
  await api.delete(`/v1/users/${id}`);
}

/** Assignable role names for the form select. */
export async function listRoles(): Promise<string[]> {
  const { data } = await api.get<{ data: string[] }>("/v1/roles");
  return data.data;
}
