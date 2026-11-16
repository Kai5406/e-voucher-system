/**
 * PMU's official beneficiary list, as the console sees it.
 *
 * The fields split into three groups on purpose, and the split is the point of
 * the screen: what PMU sent, what the system made of it, and where the
 * marry-up stands. Somebody resolving a doubtful row has to be able to see the
 * typo — "the list says TSBS757, the card says H6AEQT1G" is the information
 * that settles it, and a tidied value would hide exactly that.
 */

export type RosterMatchState = "UNMATCHED" | "MATCHED" | "DISCARDED";

export type RosterMatchMethod = "NATIONAL_ID" | "NAME" | "MANUAL" | "OFFICE";

export interface RosterEntry {
  id: string;
  /** e.g. "MZS014-0001 · Lemson Ziwa" */
  label: string;

  // What PMU sent, untouched.
  serial: string | null;
  name: string | null;
  national_id: string | null;
  gender: string | null;
  fo_code: string | null;
  fo_name: string | null;
  add: string | null;
  district_name: string | null;
  epa_name: string | null;
  section_name: string | null;

  // What the system made of it.
  national_id_well_formed: boolean;
  resolved_gender: string | null;
  /** True once the row resolved to a real district, EPA and section. */
  placed: boolean;
  district_id: string | null;
  epa_id: string | null;
  section_id: string | null;

  // Where the marry-up stands.
  match_state: RosterMatchState;
  match_state_label: string;
  match_method: RosterMatchMethod | null;
  match_method_label: string | null;
  match_note: string | null;
  matched_at: string | null;
  farmer_id: string | null;
  farmer?: {
    id: string;
    farmer_code: string | null;
    full_name: string;
    national_id: string | null;
    // On the line's own page only.
    gender?: string | null;
    age?: number | null;
    phone?: string | null;
    has_photo?: boolean;
    validation_status?: string | null;
    created_at?: string | null;
    fingerprint_count?: number | null;
    group_name?: string | null;
  } | null;
  matched_by?: { id: string; name: string } | null;

  // Where it came from, so a row can be read back against the file.
  source_file: string;
  source_sheet: string | null;
  source_row: number;
}

export interface RosterProgress {
  total: number;
  matched: number;
  discarded: number;
  unmatched: number;
  /** Rows PMU sent with no usable national ID at all. */
  no_usable_national_id: number;
}

export const MATCH_STATE_LABELS: Record<RosterMatchState, string> = {
  UNMATCHED: "Not verified",
  MATCHED: "Verified",
  DISCARDED: "Excluded",
};

/**
 * UNMATCHED is not a failure and not a rejection — it is where every row
 * starts and a perfectly valid place for one to end. The colour choice says
 * so: neutral, not red.
 */
export const MATCH_STATE_COLOURS: Record<
  RosterMatchState,
  "default" | "success" | "warning"
> = {
  UNMATCHED: "default",
  MATCHED: "success",
  DISCARDED: "warning",
};

/** One uploaded file and how its run went. */
export interface ImportBatch {
  id: string;
  type: string;
  type_label: string;
  mode: "dry_run" | "commit";
  status: string;
  status_label: string;
  is_final: boolean;
  original_name: string;
  format_detected: string | null;
  total_rows: number | null;
  processed_rows: number | null;
  created_count: number;
  updated_count: number;
  skipped_count: number;
  warning_count: number;
  error_count: number;
  summary: Record<string, unknown> | null;
  failure_message: string | null;
  uploaded_by: { id: string; name: string; email: string } | null;
  started_at: string | null;
  finished_at: string | null;
  created_at: string | null;
}

export interface ImportBatchError {
  id: string;
  row_number: number | null;
  severity: string;
  severity_label?: string;
  type: string;
  type_label?: string;
  column: string | null;
  message: string;
  context: Record<string, unknown> | null;
}
