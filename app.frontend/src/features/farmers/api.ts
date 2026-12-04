import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { FarmerRecord } from "./types";

export interface FarmerPayload {
  group_id: string;
  ta_id?: string | null;
  gvh_id?: string | null;
  village_id?: string | null;
  section_id?: string | null;
  full_name: string;
  national_id: string;
  phone: string;
  /** null = as the group. */
  language?: "en" | "ny" | "tum" | null;
  gender: "M" | "F";
  age: number;
  household_size: number;
  farm_size_ha?: number | null;
  disability_status?: "NONE" | "PHYSICAL" | "VISUAL" | "HEARING";
  biometric_ref?: string | null;
  office_role?: "CHAIRPERSON" | "SECRETARY" | "TREASURER" | null;
  validation_status?: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
}

export async function listFarmers(): Promise<FarmerRecord[]> {
  const { data } = await api.get<{ data: FarmerRecord[] }>("/v1/farmers", {
    params: { all: 1 },
  });
  return data.data;
}

export interface FarmerPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  validation_status?: string;
  gender?: string;
  group_id?: string;
  district_id?: string;
  epa_id?: string;
  sort?: string;
}

export interface FarmerPage {
  data: FarmerRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function pageFarmers(params: FarmerPageParams = {}): Promise<FarmerPage> {
  // Drop empty params so they don't leak as `?validation_status=` on the URL.
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<FarmerPage>("/v1/farmers", { params: cleaned });
  return data;
}

export async function getFarmer(id: string): Promise<FarmerRecord> {
  const { data } = await api.get<{ data: FarmerRecord }>(`/v1/farmers/${id}`);
  return data.data;
}

/**
 * The beneficiary's photograph, as a blob.
 *
 * A blob rather than a URL for an `<img src>`. The route is behind
 * `farmers.view_photo` and needs the bearer token, which a plain `src` does
 * not send — it would 401 and render a broken-image icon with no explanation.
 * It also means there is no URL to paste into a chat and open without the
 * grant.
 */
/** One finger on file, as the console sees it. Never the template. */
export interface FingerprintOnFile {
  finger: string;
  finger_label: string;
  quality: number | null;
  strong: boolean;
  captured_at: string | null;
  captured_via: string | null;
  identity_check: string | null;
  device_model: string | null;
  captured_by?: { id: string; name: string } | null;
}

export interface FingerprintsOnFile {
  prints: FingerprintOnFile[];
  required: number;
  missing: string[];
}

export async function listFingerprints(farmerId: string): Promise<FingerprintsOnFile> {
  const { data } = await api.get<{
    data: FingerprintOnFile[];
    meta: { fingers_required: number; missing: string[] };
  }>(`/v1/farmers/${farmerId}/fingerprints`);
  return { prints: data.data, required: data.meta.fingers_required, missing: data.meta.missing };
}

/** `thumb` is a 48x64 list avatar, about 2 KB against 45 KB for the portrait. */
export async function getFarmerPhoto(id: string, size?: "thumb"): Promise<Blob> {
  const { data } = await api.get<Blob>(`/v1/farmers/${id}/photo`, {
    responseType: "blob",
    params: size ? { size } : undefined,
  });
  return data;
}

export async function createFarmer(payload: FarmerPayload): Promise<FarmerRecord> {
  const { data } = await api.post<{ data: FarmerRecord }>("/v1/farmers", payload);
  return data.data;
}

export async function updateFarmer(id: string, payload: FarmerPayload): Promise<FarmerRecord> {
  const { data } = await api.put<{ data: FarmerRecord }>(`/v1/farmers/${id}`, payload);
  return data.data;
}

export async function deleteFarmer(id: string): Promise<void> {
  await api.delete(`/v1/farmers/${id}`);
}

export async function changeFarmerValidation(
  id: string,
  status: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED",
  note?: string,
): Promise<FarmerRecord> {
  const { data } = await api.post<{ data: FarmerRecord }>(`/v1/farmers/${id}/validation`, {
    status,
    note: note ?? null,
  });
  return data.data;
}

export async function bulkValidateFarmers(payload: {
  farmer_ids: string[];
  status: "VALIDATED" | "REJECTED" | "DEREGISTERED" | "PENDING";
  note?: string;
}): Promise<{ updated: number }> {
  const { data } = await api.post<{ data: { updated: number } }>(
    "/v1/farmers/bulk/validation",
    payload,
  );
  return data.data;
}

/** Stream a filter-aware farmer CSV from the backend and trigger a browser download. */
export async function exportFarmersCsv(params: Omit<FarmerPageParams, "page" | "per_page"> = {}): Promise<void> {
  await downloadFile("/v1/farmers/export", `farmers-${todayStamp()}.csv`, params);
}

export async function bulkDeleteFarmers(farmerIds: string[]): Promise<{ deleted: number }> {
  const { data } = await api.post<{ data: { deleted: number } }>("/v1/farmers/bulk/delete", {
    farmer_ids: farmerIds,
  });
  return data.data;
}

// ── Controlled recapture ────────────────────────────────────────────────────

export type RecapturePart = "DETAILS" | "PHOTO" | "FINGERPRINTS";

export interface RecapturePermit {
  id: string;
  scope: RecapturePart[];
  done: RecapturePart[];
  reason: string;
  /** Started by the field officer on the phone, not allowed by the office. */
  self_granted: boolean;
  granted_by: string | null;
  granted_at: string | null;
  expires_at: string | null;
  active: boolean;
  closed_at: string | null;
  close_reason: "COMPLETED" | "REVOKED" | "REPLACED" | null;
  closed_by: string | null;
}

export interface FarmerRevision {
  id: string;
  part: RecapturePart;
  source: string;
  device: string | null;
  changes: Record<string, unknown>;
  permit_id: string | null;
  by: string | null;
  at: string | null;
}

export interface RecaptureTrail {
  active: RecapturePermit | null;
  permits: RecapturePermit[];
  revisions: FarmerRevision[];
}

export async function getRecaptureTrail(farmerId: string): Promise<RecaptureTrail> {
  const { data } = await api.get<{ data: RecaptureTrail }>(`/v1/farmers/${farmerId}/recaptures`);
  return data.data;
}

export async function allowRecapture(farmerId: string, scope: RecapturePart[], reason: string): Promise<RecapturePermit> {
  const { data } = await api.post<{ data: RecapturePermit }>(`/v1/farmers/${farmerId}/recapture-permits`, { scope, reason });
  return data.data;
}

export async function revokeRecapture(permitId: string): Promise<void> {
  await api.post(`/v1/recapture-permits/${permitId}/revoke`);
}
