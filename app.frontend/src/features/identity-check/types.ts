export interface CheckedBeneficiary {
  id: string;
  farmer_code: string;
  full_name: string;
  national_id: string | null;
  gender: string | null;
  age: number | null;
  phone: string | null;
  group: string | null;
  group_code: string | null;
  village: string | null;
}

export interface ServedFingerprint {
  finger: string;
  finger_label: string;
  template_format: string;
  /**
   * The stored template. The only place in this API that returns one.
   *
   * It goes straight to the local bridge for comparison and is never
   * displayed, logged or kept past the check.
   */
  template: string;
  quality: number | null;
  captured_at: string | null;
}

export interface IdentityLookup {
  beneficiary: CheckedBeneficiary;
  fingerprints: ServedFingerprint[];
  /**
   * Quote this when redeeming after a successful match. It is what turns "the
   * scanner said it matched" into a claim tied to a timed, attributable server
   * event. Null when nobody is enrolled: there was nothing to match against,
   * so there is nothing to vouch for.
   */
  verificationTicket: string | null;
  verificationTicketExpiresAt: string | null;
  enrolledFingers: string[];
}

/** ANSI/ISO finger positions 1-10, matching the server's FingerPosition enum. */
export const FINGER_CODE: Record<string, number> = {
  RIGHT_THUMB: 1,
  RIGHT_INDEX: 2,
  RIGHT_MIDDLE: 3,
  RIGHT_RING: 4,
  RIGHT_LITTLE: 5,
  LEFT_THUMB: 6,
  LEFT_INDEX: 7,
  LEFT_MIDDLE: 8,
  LEFT_RING: 9,
  LEFT_LITTLE: 10,
};
