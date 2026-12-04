import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type {
  ImportBatch,
  ImportBatchError,
  RosterEntry,
  RosterMatchMethod,
  RosterProgress,
} from "./types";

export interface RosterPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  match_state?: string;
  source_fo_code?: string;
  district_id?: string;
  epa_id?: string;
  section_id?: string;
  /**
   * The cleaning worklist: rows with no usable national ID, a malformed one,
   * or a section that did not resolve. These are the rows somebody has to do
   * something about, which is a different question from whether a beneficiary
   * has been found yet.
   */
  needs_attention?: 1;
}

export interface RosterPage {
  data: RosterEntry[];
  meta: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}

export async function pageRoster(params: RosterPageParams): Promise<RosterPage> {
  const { data } = await api.get<RosterPage>("/v1/roster", { params });
  return data;
}

/** The beneficiary list as CSV, with the same filters as the screen. */
export async function exportRosterCsv(params: Omit<RosterPageParams, "page" | "per_page"> = {}): Promise<void> {
  await downloadFile("/v1/roster/export", `beneficiary-list-${todayStamp()}.csv`, params);
}

export async function getRosterEntry(id: string): Promise<RosterEntry> {
  const { data } = await api.get<{ data: RosterEntry }>(`/v1/roster/${id}`);
  return data.data;
}

export async function getRosterProgress(
  foCode?: string,
): Promise<RosterProgress> {
  const { data } = await api.get<{ data: RosterProgress }>("/v1/roster/progress", {
    params: foCode ? { fo_code: foCode } : undefined,
  });
  return data.data;
}

export interface RosterSuggestion {
  score: number;
  reasons: string[];
  entry: RosterEntry;
}

/**
 * Candidates for a person, ranked and explained.
 *
 * The reasons matter as much as the order. "National ID matches exactly" is
 * something a clerk can act on; a bare score is something they have to trust
 * blindly, and a clerk who cannot see why will either accept everything or
 * nothing.
 */
export async function suggestRosterMatches(body: {
  name?: string;
  national_id?: string;
  fo_code?: string;
  gender?: string;
}): Promise<{ data: RosterSuggestion[]; meta: { progress: RosterProgress } }> {
  const { data } = await api.post<{
    data: RosterSuggestion[];
    meta: { progress: RosterProgress };
  }>("/v1/roster/suggest", body);
  return data;
}

export async function bindRosterEntry(body: {
  roster_entry_id: string;
  farmer_id: string;
  match_method: RosterMatchMethod;
  match_note?: string;
}): Promise<RosterEntry> {
  const { data } = await api.post<{ data: RosterEntry }>("/v1/roster/bind", body);
  return data.data;
}

/** Release a line. The farmer stays enrolled; only the claim is undone. */
export async function unbindRosterEntry(
  id: string,
  reason?: string,
): Promise<RosterEntry> {
  const { data } = await api.post<{ data: RosterEntry }>(
    `/v1/roster/${id}/unbind`,
    { reason },
  );
  return data.data;
}

/**
 * Set a line aside: a duplicate, somebody who moved away or died. A reason is
 * required, because this is what makes a listed beneficiary vanish from the
 * worklist and somebody will ask why in six months.
 */
export async function discardRosterEntry(
  id: string,
  reason: string,
): Promise<RosterEntry> {
  const { data } = await api.post<{ data: RosterEntry }>(
    `/v1/roster/${id}/discard`,
    { reason },
  );
  return data.data;
}

/* -------------------------------------------------------------------------- */
/* Loading PMU's file                                                          */
/* -------------------------------------------------------------------------- */

export interface ImportPage {
  data: ImportBatch[];
  meta: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}

export async function pageImports(params: {
  page?: number;
  per_page?: number;
}): Promise<ImportPage> {
  const { data } = await api.get<ImportPage>("/v1/imports", { params });
  return data;
}

export async function getImport(id: string): Promise<ImportBatch> {
  const { data } = await api.get<{ data: ImportBatch }>(`/v1/imports/${id}`);
  return data.data;
}

/**
 * Upload a file.
 *
 * `mode` is the whole safety story. A dry run does identical work to a commit
 * — every row parsed, every lookup resolved, every complaint recorded — and
 * then rolls the transaction back. So the worklist you read after a dry run is
 * exactly the worklist a commit would produce, which is what makes it safe to
 * look before you leap on a file of 23,000 beneficiaries.
 */
export async function uploadImport(
  file: File,
  mode: "dry_run" | "commit",
  onProgress?: (percent: number) => void,
): Promise<ImportBatch> {
  const body = new FormData();
  body.append("file", file);
  body.append("type", "beneficiary_roster");
  body.append("mode", mode);

  const { data } = await api.post<{ data: ImportBatch }>("/v1/imports", body, {
    onUploadProgress: (event) => {
      if (!onProgress || !event.total) return;
      onProgress(Math.round((event.loaded / event.total) * 100));
    },
  });
  return data.data;
}

export async function listImportErrors(
  id: string,
  params: { page?: number; per_page?: number; severity?: string } = {},
): Promise<{
  data: ImportBatchError[];
  meta: { current_page: number; total: number; last_page: number };
}> {
  const { data } = await api.get<{
    data: ImportBatchError[];
    meta: { current_page: number; total: number; last_page: number };
  }>(`/v1/imports/${id}/errors`, { params });
  return data;
}

export async function cancelImport(id: string): Promise<ImportBatch> {
  const { data } = await api.post<{ data: ImportBatch }>(
    `/v1/imports/${id}/cancel`,
  );
  return data.data;
}
