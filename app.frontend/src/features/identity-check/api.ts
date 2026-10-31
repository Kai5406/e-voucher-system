import { api } from "../../lib/api";
import type { CheckedBeneficiary, IdentityLookup, ServedFingerprint } from "./types";

interface LookupResponse {
  data: {
    beneficiary: CheckedBeneficiary;
    fingerprints: ServedFingerprint[];
  };
  meta: {
    fingerprints_served: number;
    verification_ticket: string | null;
    verification_ticket_expires_at: string | null;
    enrolled_fingers: string[];
  };
}

/**
 * Fetch the stored fingerprint(s) for ONE claimed national ID.
 *
 * This is a 1:1 lookup, not a search. The person says who they are, the server
 * hands back that person's templates, and the scanner decides whether the
 * finger in front of it belongs to them. Searching the whole database instead
 * would multiply the chance of a false accept by the number of people in it.
 *
 * Every call is audited on the server whether it matches or not, so a run of
 * lookups against IDs that do not exist is visible.
 *
 * A 404 means "no beneficiary holds that ID" and "that is not a valid ID"
 * without distinguishing them — the server does that deliberately, and the
 * difference lives in the audit log.
 */
export interface IdentityClaim {
  /** The number on the card the person produced. */
  nationalId?: string;
  /**
   * The beneficiary the server already named — a voucher's, at a redemption
   * counter. Exactly one of the two, never both: an ambiguous claim is worse
   * than no claim, and the server refuses it.
   */
  farmerId?: string;
  finger?: string;
}

export async function lookupIdentity(claim: IdentityClaim): Promise<IdentityLookup> {
  const { data } = await api.post<LookupResponse>("/v1/verify/identity", {
    ...(claim.nationalId ? { national_id: claim.nationalId } : {}),
    ...(claim.farmerId ? { farmer_id: claim.farmerId } : {}),
    ...(claim.finger ? { finger: claim.finger } : {}),
  });

  return {
    beneficiary: data.data.beneficiary,
    fingerprints: data.data.fingerprints,
    verificationTicket: data.meta.verification_ticket,
    verificationTicketExpiresAt: data.meta.verification_ticket_expires_at,
    enrolledFingers: data.meta.enrolled_fingers,
  };
}

/** The card-in-hand case, kept as its own name because that is how it reads. */
export async function lookupByNationalId(
  nationalId: string,
  finger?: string,
): Promise<IdentityLookup> {
  return lookupIdentity({ nationalId, finger });
}

/** The server's own sentence, which is usually better than anything invented here. */
export function lookupErrorMessage(err: unknown): string {
  if (!err || typeof err !== "object" || !("response" in err)) {
    return "Unable to reach the server.";
  }

  const response = (err as { response?: { status?: number; data?: { message?: string } } }).response;

  if (response?.status === 404) {
    return response.data?.message ?? "No beneficiary was found for that National ID.";
  }
  if (response?.status === 422) {
    return response.data?.message ?? "The National ID is not in a valid format.";
  }
  if (response?.status === 429) {
    return "Too many lookups in a short period. Wait one minute and try again.";
  }
  if (response?.status === 403) {
    return "You do not have permission to look up a beneficiary's fingerprint.";
  }

  return response?.data?.message ?? "Unable to look up that National ID.";
}
