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
export async function lookupByNationalId(
  nationalId: string,
  finger?: string,
): Promise<IdentityLookup> {
  const { data } = await api.post<LookupResponse>("/v1/verify/identity", {
    national_id: nationalId,
    ...(finger ? { finger } : {}),
  });

  return {
    beneficiary: data.data.beneficiary,
    fingerprints: data.data.fingerprints,
    verificationTicket: data.meta.verification_ticket,
    verificationTicketExpiresAt: data.meta.verification_ticket_expires_at,
    enrolledFingers: data.meta.enrolled_fingers,
  };
}

/** The server's own sentence, which is usually better than anything invented here. */
export function lookupErrorMessage(err: unknown): string {
  if (!err || typeof err !== "object" || !("response" in err)) {
    return "Could not reach the server.";
  }

  const response = (err as { response?: { status?: number; data?: { message?: string } } }).response;

  if (response?.status === 404) {
    return response.data?.message ?? "No beneficiary was found for that National ID.";
  }
  if (response?.status === 422) {
    return response.data?.message ?? "That National ID does not look right.";
  }
  if (response?.status === 429) {
    return "Too many lookups in a short time. Wait a minute and try again.";
  }
  if (response?.status === 403) {
    return "You do not have permission to look up a beneficiary's fingerprint.";
  }

  return response?.data?.message ?? "Could not look that National ID up.";
}
