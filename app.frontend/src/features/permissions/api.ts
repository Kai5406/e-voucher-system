import { api } from "../../lib/api";
import type { Level, PermissionMatrix, RoleEntry, SyncResult } from "./types";

export async function getMatrix(): Promise<PermissionMatrix> {
  const { data } = await api.get<{ data: PermissionMatrix }>("/v1/permissions/matrix");
  return data.data;
}

export async function syncPermissions(): Promise<SyncResult> {
  const { data } = await api.post<{ data: SyncResult }>("/v1/permissions/sync");
  return data.data;
}

export async function createRole(name: string): Promise<RoleEntry> {
  const { data } = await api.post<{ data: RoleEntry }>("/v1/roles", { name });
  return data.data;
}

export async function updateRole(id: string, name: string): Promise<RoleEntry> {
  const { data } = await api.patch<{ data: RoleEntry }>(`/v1/roles/${id}`, { name });
  return data.data;
}

export async function deleteRole(id: string): Promise<void> {
  await api.delete(`/v1/roles/${id}`);
}

export async function setRoleLevel(
  roleId: string,
  moduleKey: string,
  level: Level,
): Promise<RoleEntry> {
  const { data } = await api.post<{ data: RoleEntry }>(
    `/v1/roles/${roleId}/permissions/set-level`,
    { module: moduleKey, level },
  );
  return data.data;
}

export async function toggleRolePermission(
  roleId: string,
  permission: string,
  granted: boolean,
): Promise<RoleEntry> {
  const { data } = await api.post<{ data: RoleEntry }>(
    `/v1/roles/${roleId}/permissions/toggle`,
    { permission, granted },
  );
  return data.data;
}
