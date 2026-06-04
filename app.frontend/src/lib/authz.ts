/**
 * Single visibility predicate used by ProtectedRoute, Sidebar nav, dashboards
 * and ResourceConfig. Permission-based:
 *
 *   - No permissions   → visible to any authenticated user (no gate).
 *   - Permissions set  → user must hold ANY one of them. Admin is the
 *                        super-role (Gate::before on the backend; `can`
 *                        always returns true for it client-side too
 *                        because the backend reports admin's `permissions`
 *                        as the full catalog).
 *
 * No `roles` parameter — role names are identifiers, not authorization.
 * Power flows from permissions.
 */
export interface Gate {
  permissions?: string[];
}

export function isVisibleToUser(
  gate: Gate,
  can: (permission: string) => boolean,
): boolean {
  const perms = gate.permissions ?? [];
  if (perms.length === 0) return true;
  return perms.some(can);
}
