import { api } from "../../lib/api";
import type {
  FormatOption,
  GenerationResult,
  NumberingStatus,
  RecalibrationResponse,
  RunSummary,
  VoucherCodeFormat,
} from "./types";

export async function getNumberingStatus(): Promise<{
  data: NumberingStatus;
  meta: { formats: FormatOption[]; fos_awaiting_numbers: string[] };
}> {
  const { data } = await api.get<{
    data: NumberingStatus;
    meta: { formats: FormatOption[]; fos_awaiting_numbers: string[] };
  }>("/v1/voucher-numbering");
  return data;
}

/**
 * Change the format for numbers issued from now on.
 *
 * Nothing already issued changes. That is the server's behaviour and it is the
 * safe one — flipping a setting must never silently invalidate a sheet
 * somebody is holding — so the UI says it rather than leaving the user to
 * wonder.
 */
export async function setNumberFormat(body: {
  format: VoucherCodeFormat;
  note?: string;
}): Promise<{ data: NumberingStatus; meta: { message: string } }> {
  const { data } = await api.post<{
    data: NumberingStatus;
    meta: { message: string };
  }>("/v1/voucher-numbering/format", body);
  return data;
}

/**
 * Put sequential numbers onto roster lines so a sheet can be printed.
 *
 * `dry_run` is explicit on every call rather than left to the server's default.
 * This function can write; the caller should have to look at the word.
 */
export async function generateNumbers(body: {
  fo_code?: string;
  dry_run: boolean;
}): Promise<{
  data: GenerationResult[];
  meta: {
    dry_run: boolean;
    fos: number;
    numbered: number;
    skipped: number;
    grants_nothing: boolean;
  };
}> {
  const { data } = await api.post<{
    data: GenerationResult[];
    meta: {
      dry_run: boolean;
      fos: number;
      numbered: number;
      skipped: number;
      grants_nothing: boolean;
    };
  }>("/v1/voucher-numbering/generate", body);
  return data;
}

/**
 * Renumber vouchers that already exist.
 *
 * The dangerous one. A dry run reports what would happen, including which
 * beneficiaries are holding a number that would stop being theirs; a real run
 * requires a reason, because renumbering is a decision somebody has to be able
 * to defend six months later.
 */
export async function recalibrateNumbers(body: {
  format: VoucherCodeFormat;
  fo_code?: string;
  dry_run: boolean;
  note?: string;
}): Promise<RecalibrationResponse> {
  const { data } = await api.post<RecalibrationResponse>(
    "/v1/voucher-numbering/recalibrate",
    body,
  );
  return data;
}

export async function listRecalibrationRuns(): Promise<RunSummary[]> {
  const { data } = await api.get<{ data: RunSummary[] }>(
    "/v1/voucher-numbering/runs",
  );
  return data.data;
}

export async function getRecalibrationRun(
  id: string,
): Promise<RecalibrationResponse> {
  const { data } = await api.get<RecalibrationResponse>(
    `/v1/voucher-numbering/runs/${id}`,
  );
  return data;
}
