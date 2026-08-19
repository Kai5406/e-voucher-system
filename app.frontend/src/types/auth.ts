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
  /**
   * Sent only by the mobile app, which generates and keeps its own UUID. Its
   * presence also tells the backend to deliver the one-time code by SMS rather
   * than email — the web console leaves it out.
   */
  device_id?: string;
}

/** Where the backend sent a one-time code, and how long the client may wait. */
export interface LoginChallenge {
  id: string;
  channel: "SMS" | "EMAIL";
  /** Partially masked, e.g. "+265••••••456" — never the full destination. */
  destination: string;
  expires_at: string;
  attempts_remaining: number;
  resend_after_seconds: number;
}

/**
 * Signing in is two-step whenever the device is unrecognised: a correct password
 * yields a challenge, and only answering it yields a session. Modelled as a
 * discriminated union so a caller cannot accidentally treat a challenge as a
 * session — which is exactly the bug that shipped an undefined user to the UI.
 */
export type LoginResult =
  | { status: "authenticated"; session: Session }
  | { status: "challenge"; challenge: LoginChallenge; message: string };
