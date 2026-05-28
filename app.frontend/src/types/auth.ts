export type Role = "admin" | "officer" | "dealer" | "mne";

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  roles: Role[];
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
