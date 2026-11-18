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
  /** Roles and permissions are those of `office`, the office being worked in. */
  permissions: string[];
  /**
   * The office being worked in. Null after signing in when the person works
   * in two or more offices and has not chosen yet. Undefined on a session
   * saved before offices existed, which works in its only office.
   */
  office?: Office | null;
  /** Every office this person can choose. Two or more shows the picker. */
  offices?: Office[];
}

/**
 * One office (tenant): a donor programme run through SAPP II, such as IFAD or
 * ILSA. Each has its own data, roles and look.
 */
export interface Office {
  id: string;
  code: string;
  name: string;
  /** How the office looks; filled in by the branding settings. */
  brand: OfficeBrand;
}

/** How an office looks. The server fills every gap with today's defaults. */
export interface OfficeBrand {
  /** e.g. "Ministry of Agriculture · SAPP II · ILSA" */
  programme_line: string;
  tagline: string | null;
  /** Hex, e.g. "#003399". */
  primary_color: string;
  accent_color: string;
  /** The funder named on pages and PDFs, e.g. "European Union". */
  donor_name: string;
  has_donor_logo: boolean;
  /** Public; changes when the logo does. Null when none is set. */
  donor_logo_url: string | null;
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

/**
 * How the second factor reaches the person.
 *
 * TOTP is the odd one out and the reason several fields below are nullable:
 * an authenticator app is not sent anywhere. The code is already on the
 * user's phone, computed from a shared secret and the clock, so there is no
 * destination to show, nothing to resend and no cooldown to wait out.
 */
export type TwoFactorChannel = "SMS" | "EMAIL" | "TOTP";

/** One way this account is allowed to pass the second factor. */
export interface ChannelChoice {
  channel: TwoFactorChannel;
  label: string;
}

/** Where the backend sent a one-time code, and how long the client may wait. */
export interface LoginChallenge {
  id: string;
  channel: TwoFactorChannel;
  /** Partially masked, e.g. "+265••••••456" — never the full destination. */
  destination: string;
  expires_at: string;
  attempts_remaining: number;
  /** Null for an authenticator app: there is nothing to resend. */
  resend_after_seconds: number | null;
  can_resend: boolean;
  /** The other ways this person could answer, so the switch needs no round trip. */
  available_channels: ChannelChoice[];
  /**
   * True when neither SMS nor email is properly configured and the code was
   * only written to a server log. Shown, never hidden — the alternative is an
   * operator who believes this deployment has two-factor authentication.
   */
  delivery_is_logged: boolean;
}

/** What second factors this account has, and what this server can deliver. */
export interface TwoFactorStatus {
  authenticator: {
    enabled: boolean;
    confirmed_at: string | null;
    recovery_codes_remaining: number;
  };
  email: { configured: boolean; usable: boolean };
  sms: { configured: boolean; usable: boolean };
  available: TwoFactorChannel[];
}

/** The two things needed to get a secret into an authenticator app. */
export interface AuthenticatorEnrolment {
  /** otpauth:// string, rendered as a QR code. */
  provisioning_uri: string;
  /** The same secret in groups of four, for a phone with no working camera. */
  manual_key: string;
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
