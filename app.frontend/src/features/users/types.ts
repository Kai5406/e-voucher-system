import type { Office, Role } from "../../types/auth";

/**
 * Classification axis — what kind of person the account is for.
 * Independent of roles (which control what they can DO).
 *
 * - INTERNAL: programme staff (admin, officer, M&E, …)
 * - DEALER:   agro-dealer; linkable to one AgroDealer shop
 * - FARMER:   beneficiary (reserved — no logins yet)
 * - EXTERNAL: partner / auditor / donor with view-only access
 */
export type UserType = "INTERNAL" | "DEALER" | "FARMER" | "EXTERNAL";

export const USER_TYPES: UserType[] = ["INTERNAL", "DEALER", "FARMER", "EXTERNAL"];

export interface UserRecord {
  id: string;
  name: string;
  email: string;
  user_type: UserType;
  role: Role | null;
  roles: Role[];
  permissions?: string[];
  /** The district a field officer works in. The handset follows it. */
  working_district_id?: string | null;
  working_district?: { id: string; name: string | null } | null;
  /** Every office this person can work in. */
  offices?: Office[];
  /** A phone has claimed this account. Only that phone can sign in. */
  device_bound?: boolean;
  device_bound_at?: string | null;
}
