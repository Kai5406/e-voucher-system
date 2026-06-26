/**
 * Roles are arbitrary names — admins can create, rename and delete any role
 * via the Roles & Permissions matrix. So Role is just `string`. Effective
 * power is determined by the permissions attached to the user's roles, not
 * by the role name.
 */
export type Role = string;

/** What kind of person the account is for — see UserType in features/users/types.ts. */
export type UserType = "INTERNAL" | "DEALER" | "FARMER" | "EXTERNAL";

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  user_type: UserType;
  roles: Role[];
  /**
   * First assigned role name. UI uses this only for display (e.g. the topbar
   * avatar tag). NEVER gate logic on this field — use `permissions` + `can()`.
   */
  role: Role | null;
  permissions: string[];
}

/** An authenticated user plus the bearer token used to call the API. */
export interface Session extends AuthUser {
  token: string;
}

export interface LoginCredentials {
  email: string;
  password: string;
}
