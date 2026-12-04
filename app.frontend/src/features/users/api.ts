import { api } from "../../lib/api";
import type { Office } from "../../types/auth";
import type { UserRecord, UserType } from "./types";

export interface UserPayload {
  name: string;
  email: string;
  user_type: UserType;
  roles: string[];
  password?: string;
  /** Null clears it. Omitted leaves it as it is. */
  working_district_id?: string | null;
  /**
   * Office ids, from the ones the editor may grant. Offices the editor does
   * not manage are never sent and never changed. Omitted = unchanged.
   */
  offices?: string[];
}

/** The offices the person editing can give access to. */
export async function listOfficeOptions(): Promise<Office[]> {
  const { data } = await api.get<{ data: Office[] }>("/v1/users/office-options");
  return data.data;
}

export interface ListUsersParams {
  /** Spatie permission name — returns only users whose roles grant that
   *  ability (plus super-role admins, who implicitly hold every ability). */
  permission?: string;
  role?: string;
  user_type?: UserType;
}

export async function listUsers(params: ListUsersParams = {}): Promise<UserRecord[]> {
  const queryParams: Record<string, string | number> = { all: 1 };
  if (params.permission) queryParams.permission = params.permission;
  if (params.role) queryParams.role = params.role;
  if (params.user_type) queryParams.user_type = params.user_type;
  const { data } = await api.get<{ data: UserRecord[] }>("/v1/users", {
    params: queryParams,
  });
  return data.data;
}

export interface UserPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  role?: string;
  user_type?: UserType;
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

/**
 * Free the phone bound to a user, so another phone can sign in to the
 * account (or another person can sign in on that phone). Also signs out
 * the old phone. Audited on the server.
 */
export async function releaseUserDevice(id: string, reason?: string): Promise<void> {
  await api.post(`/v1/users/${id}/release-device`, reason ? { reason } : {});
}

/** Assignable role names for the form select. */
export async function listRoles(): Promise<string[]> {
  const { data } = await api.get<{ data: string[] }>("/v1/roles");
  return data.data;
}
