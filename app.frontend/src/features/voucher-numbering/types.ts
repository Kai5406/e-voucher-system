/** How voucher numbers are made. Mirrors `App\Enums\VoucherCodeFormat`. */
export type VoucherCodeFormat = "RANDOM" | "SEQUENTIAL";

export interface FormatOption {
  value: VoucherCodeFormat;
  label: string;
  example: string;
  /**
   * Whether holding one code tells you anything about another.
   *
   * Carried from the server rather than decided here, and shown in the UI
   * rather than buried in a document: a sequential number is guessable by
   * design, and the person choosing the format is the person who needs to know
   * that before they choose.
   */
  guessable: boolean;
  /** Whether numbers can exist before enrolment, which is what lets a sheet be printed. */
  can_pre_generate: boolean;
}

export interface NumberingStatus {
  format: VoucherCodeFormat;
  format_label: string;
  guessable: boolean;
  roster_total: number;
  roster_numbered: number;
  roster_unnumbered: number;
  fos_awaiting: number;
}

export interface GenerationResult {
  fo_code: string;
  numbered: number;
  skipped: number;
  first: string | null;
  last: string | null;
  problems: string[];
}

export type RecalibrationMode = "DRY_RUN" | "APPLIED";

export interface RecalibrationRun {
  id: string;
  mode: RecalibrationMode;
  applied: boolean;
  from_format: VoucherCodeFormat | null;
  to_format: VoucherCodeFormat;
  scope_fo_code: string | null;
  vouchers_examined: number;
  vouchers_renumbered: number;
  roster_lines_numbered: number;
  /**
   * Beneficiaries whose number changed after it had already been printed or
   * sent. The actionable part: these people must be told.
   */
  reprints_needed: number;
  problems: string[];
  note: string | null;
  performed_at: string | null;
}

export interface ReprintGroup {
  fo_code: string | null;
  fo_name: string | null;
  beneficiaries: number;
  codes: {
    farmer_name: string | null;
    farmer_code: string | null;
    old_code: string;
    new_code: string;
  }[];
}

export interface RecalibrationResponse {
  data: RecalibrationRun;
  meta: {
    needs_follow_up: boolean;
    reprints: ReprintGroup[];
    /** Always true, and said out loud: an old number still works at a counter. */
    retired_codes_still_work: boolean;
  };
}

export interface RunSummary {
  id: string;
  mode: RecalibrationMode;
  from_format: VoucherCodeFormat | null;
  to_format: VoucherCodeFormat;
  scope_fo_code: string | null;
  vouchers_renumbered: number;
  reprints_needed: number;
  needs_follow_up: boolean;
  performed_by: string | null;
  created_at: string | null;
}
