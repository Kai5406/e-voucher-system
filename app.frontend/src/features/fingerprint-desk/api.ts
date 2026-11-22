import { api } from "../../lib/api";
import type { FarmerRecord } from "../farmers/types";

/**
 * The fingerprint desk.
 *
 * The handset verifies somebody and takes their photo; when its scanner will
 * not read, the person walks to a PC and their fingers are taken here. The
 * queue is everyone still short of the fingers the programme needs.
 */

export interface DeskQueueParams {
  search?: string;
  /** YYYY-MM-DD. The desk normally works today's people. */
  since?: string;
  page?: number;
  /**
   * Everyone, not only those short of fingers: for somebody allowed to
   * recapture, who must be able to bring anybody to the desk.
   */
  everyone?: boolean;
}

export interface DeskQueue {
  data: FarmerRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function deskQueue(params: DeskQueueParams = {}): Promise<DeskQueue> {
  const { everyone, ...rest } = params;
  const cleaned: Record<string, string | number> = { per_page: 50, sort: "-created_at" };
  if (!everyone) cleaned.fingers = "pending";
  Object.entries(rest).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<DeskQueue>("/v1/farmers", { params: cleaned });
  return data;
}

export interface FingersOnFile {
  onFile: string[];
  missing: string[];
  required: number;
}

/** Which fingers this person already has, and which the desk still needs. */
export async function fingersOnFile(farmerId: string): Promise<FingersOnFile> {
  const { data } = await api.get<{
    data: { finger: string }[];
    meta: { fingers_required: number; missing: string[] };
  }>(`/v1/farmers/${farmerId}/fingerprints`);

  return {
    onFile: data.data.map((row) => row.finger),
    missing: data.meta.missing,
    required: data.meta.fingers_required,
  };
}

/**
 * How the desk officer knew this was the person the handset saw. The server
 * refuses a desk capture without one, refuses PHOTO when there is no photo on
 * file, and refuses a typed National ID that is not the one on file.
 */
export type IdentityCheck =
  | { kind: "PHOTO" }
  | { kind: "NATIONAL_ID"; nationalId: string };

export interface DeskCapture {
  finger: string;
  template: string;
  format: string;
  quality: number;
  deviceModel: string | null;
  deviceSerial: string | null;
}

/**
 * Save every finger read at the desk together. The server stores all of them
 * or none: a refusal leaves what was on file untouched.
 */
export async function saveFingerprintSet(
  farmerId: string,
  captures: DeskCapture[],
  check: IdentityCheck,
  /** A recapture the office allowed: the set replaces every finger on file. */
  recapturePermitId?: string,
): Promise<{ fingersOnFile: number; required: number }> {
  const { data } = await api.post<{ meta: { fingers_on_file: number; fingers_required: number } }>(
    `/v1/farmers/${farmerId}/fingerprints/set`,
    {
      fingers: captures.map((capture) => ({
        finger: capture.finger,
        template_format: capture.format,
        template: capture.template,
        quality: capture.quality,
        device_model: capture.deviceModel,
        device_serial: capture.deviceSerial,
      })),
      captured_at: new Date().toISOString(),
      captured_via: "DESK",
      identity_check: check.kind,
      confirm_national_id: check.kind === "NATIONAL_ID" ? check.nationalId : undefined,
      recapture_permit_id: recapturePermitId,
    },
  );

  return { fingersOnFile: data.meta.fingers_on_file, required: data.meta.fingers_required };
}
