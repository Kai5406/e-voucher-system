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
}

export interface DeskQueue {
  data: FarmerRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function deskQueue(params: DeskQueueParams = {}): Promise<DeskQueue> {
  const cleaned: Record<string, string | number> = { fingers: "pending", per_page: 50, sort: "-created_at" };
  Object.entries(params).forEach(([k, v]) => {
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

export async function saveDeskFinger(
  farmerId: string,
  capture: DeskCapture,
  check: IdentityCheck,
  /** A recapture the office allowed: the first finger clears the old set. */
  recapturePermitId?: string,
): Promise<{ fingersOnFile: number; required: number }> {
  const { data } = await api.post<{ meta: { fingers_on_file: number; fingers_required: number } }>(
    `/v1/farmers/${farmerId}/fingerprints`,
    {
      finger: capture.finger,
      template_format: capture.format,
      template: capture.template,
      quality: capture.quality,
      device_model: capture.deviceModel,
      device_serial: capture.deviceSerial,
      captured_at: new Date().toISOString(),
      captured_via: "DESK",
      identity_check: check.kind,
      confirm_national_id: check.kind === "NATIONAL_ID" ? check.nationalId : undefined,
      recapture_permit_id: recapturePermitId,
    },
  );

  return { fingersOnFile: data.meta.fingers_on_file, required: data.meta.fingers_required };
}
