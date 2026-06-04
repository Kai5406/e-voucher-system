export type Level = "NONE" | "READ" | "FULL";

export interface PermissionAction {
  key: string;
  label: string;
}

export interface PermissionModule {
  key: string;
  label: string;
  view: string;
  update: string;
  actions: PermissionAction[];
}

export interface RoleEntry {
  id: string;
  name: string;
  is_core: boolean;
  is_super: boolean;
  users_count?: number;
  permissions: string[];
}

export interface PermissionMatrix {
  modules: PermissionModule[];
  roles: RoleEntry[];
}

export interface SyncResult {
  created: number;
  removed: number;
  total: number;
}
