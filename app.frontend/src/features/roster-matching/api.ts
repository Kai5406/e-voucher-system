import { api } from "../../lib/api";
import type { RosterEntry } from "../roster/types";

/**
 * The matching queue: verified farmers with no line on PMU's list, each with
 * the lines that might be theirs. The server ranks; a person confirms.
 */

export interface QueueFarmer {
  id: string;
  farmer_code: string | null;
  full_name: string;
  national_id: string | null;
  gender: string | null;
  age: number | null;
  has_photo: boolean;
  created_at: string | null;
  group: { id: string; name: string; group_code: string | null } | null;
}

export interface QueueCandidate {
  score: number;
  reasons: string[];
  entry: RosterEntry;
}

export interface QueueItem {
  farmer: QueueFarmer;
  candidates: QueueCandidate[];
}

export interface QueuePage {
  data: QueueItem[];
  meta: { current_page: number; last_page: number; total: number; checked: number };
}

export async function matchingQueue(params: { page?: number; search?: string; district_id?: string }): Promise<QueuePage> {
  const { data } = await api.get<QueuePage>("/v1/roster/reconcile", { params });
  return data;
}

/** One farmer's case: where they stand, and the lines that might be theirs. */
export interface FarmerCase {
  farmer: QueueFarmer;
  status: "ON_LIST" | "TO_CHECK" | "NOT_ON_LIST";
  entry: RosterEntry | null;
  checked: { at: string; by: string | null; note: string | null } | null;
  candidates: QueueCandidate[];
}

export async function farmerCase(farmerId: string): Promise<FarmerCase> {
  const { data } = await api.get<{ data: FarmerCase }>(`/v1/roster/reconcile/${farmerId}`);
  return data.data;
}

export async function confirmMatch(farmerId: string, rosterEntryId: string, note: string): Promise<void> {
  await api.post(`/v1/roster/reconcile/${farmerId}/confirm`, { roster_entry_id: rosterEntryId, note });
}

export async function markNotOnList(farmerId: string, note: string): Promise<void> {
  await api.post(`/v1/roster/reconcile/${farmerId}/not-on-list`, { note });
}

export async function reopenMatch(farmerId: string): Promise<void> {
  await api.post(`/v1/roster/reconcile/${farmerId}/reopen`);
}
