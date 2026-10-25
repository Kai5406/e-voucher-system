export type VoucherCodeFormat = "RANDOM" | "SEQUENTIAL";
export type VerificationPolicy = "SECOND_FACTOR" | "BIOMETRIC";

/** One farmer organisation, as the sheet index lists it. */
export interface SheetFo {
  fo_code: string;
  fo_name: string | null;
  lines_total: number;
  lines_numbered: number;
  lines_unnumbered: number;
  /** False when nobody in the FO has a number yet — there is nothing to print. */
  printable: boolean;
  prints: number;
  last_printed_at: string | null;
}

/** One line of the sheet. */
export interface SheetRow {
  id: string;
  serial: string | null;
  name: string | null;
  gender: string | null;
  national_id: string | null;
  section: string | null;
  voucher_code: string | null;
  /** The roster line has been bound to a registered farmer. Not an entitlement. */
  enrolled: boolean;
  enrolled_name: string | null;
}

export interface SheetPreview {
  fo_code: string;
  fo_name: string | null;
  district_name: string | null;
  epa_name: string | null;
  code_format: VoucherCodeFormat;
  verification_policy: VerificationPolicy;
  totals: {
    lines_total: number;
    lines_numbered: number;
    lines_unnumbered: number;
    lines_enrolled: number;
  };
  first_code: string | null;
  last_code: string | null;
  rows: SheetRow[];
  /** On PMU's list, no number yet. Shown, never dropped. */
  unnumbered_rows: SheetRow[];
}

/** One sheet that left the building. */
export interface SheetPrint {
  id: string;
  /** The short code printed on every page, e.g. "PR-5C6E4A4A". */
  reference: string;
  fo_code: string;
  fo_name: string | null;
  district_name: string | null;
  reprint_number: number;
  lines_total: number;
  lines_numbered: number;
  lines_unnumbered: number;
  code_format: VoucherCodeFormat;
  code_range: [string | null, string | null];
  printed_by: string | null;
  printed_at: string | null;
  note: string | null;
}

export interface SheetPreviewResponse {
  data: SheetPreview;
  meta: {
    code_format_label: string;
    code_format_guessable: boolean;
    verification_policy_label: string;
    printable: boolean;
    prints: SheetPrint[];
    grants_nothing: boolean;
  };
}
