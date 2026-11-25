import { api } from "../../lib/api";
import type { Station } from "../remote-scanner/api";

/**
 * "Send to PC" at the counter — the PC side.
 *
 * A dealer's phone whose fingerprint scanner fails sends the fingerprint
 * check here. This computer reads the finger, matches it against the
 * person's own enrolment through the scanner bridge, and the check's ticket
 * goes back to the phone, which completes the hand-over.
 *
 * Stations are the same as the field desk's; the requests are checks
 * (kind VERIFY), and this page only ever sees those.
 */

export type { Station };

export interface CounterCheck {
  id: string;
  /** The person to check: the beneficiary, or the group leader collecting. */
  farmer_id: string;
  full_name: string;
  /** The last four characters of the National ID, to tell namesakes apart. */
  national_id_tail: string | null;
  voucher_code: string | null;
  requested_by: string | null;
  requested_at: string | null;
  expires_at: string;
}

export async function getCounterStation(): Promise<Station | null> {
  const { data } = await api.get<{ data: Station | null }>("/v1/remote-verify/station");
  return data.data;
}

/** Open this user's station, or give the open one a fresh code. */
export async function openCounterStation(label?: string): Promise<Station> {
  const { data } = await api.post<{ data: Station }>("/v1/remote-verify/station", { label: label || undefined });
  return data.data;
}

export async function closeCounterStation(id: string): Promise<void> {
  await api.post(`/v1/remote-verify/stations/${id}/close`);
}

export async function waitingChecks(stationId: string): Promise<CounterCheck[]> {
  const { data } = await api.get<{ data: CounterCheck[] }>(`/v1/remote-verify/stations/${stationId}/waiting`);
  return data.data;
}

export async function completeCheck(
  id: string,
  result: { ticketId: string; score: number; finger: string },
): Promise<void> {
  await api.post(`/v1/remote-verify/requests/${id}/complete`, {
    verification_ticket_id: result.ticketId,
    verification_score: result.score,
    verification_finger: result.finger,
  });
}

export async function cancelCheck(id: string): Promise<void> {
  await api.post(`/v1/remote-verify/requests/${id}/cancel`);
}
