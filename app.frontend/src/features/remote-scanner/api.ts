import { api } from "../../lib/api";

/**
 * "Send to PC" — the PC side.
 *
 * This computer becomes a station with a six-digit pairing code. A handset
 * that typed the code can send one beneficiary's fingerprint step here; the
 * officer confirms the face against the handset's photo, takes the fingers on
 * this computer's reader, and sends them back to the handset.
 */

export interface Station {
  id: string;
  label: string;
  pair_code: string | null;
  pair_code_expires_at: string | null;
  paired: { name: string | null; paired_at: string | null }[];
}

export interface RemoteRequest {
  id: string;
  full_name: string;
  national_id: string;
  fingers: string[];
  /** Base64 JPEG from the handset. Deleted on the server once answered. */
  photo: string | null;
  /**
   * HANDSET: taken by the phone now. ON_FILE: the phone sent none (a
   * fingers-only recapture), so this is the photo already on the record.
   */
  photo_source?: "HANDSET" | "ON_FILE" | null;
  requested_by: string | null;
  requested_at: string | null;
  expires_at: string;
}

export interface RemoteCapture {
  finger: string;
  template: string;
  template_format: string;
  quality: number;
  device_model: string | null;
  device_serial: string | null;
}

export async function getStation(): Promise<Station | null> {
  const { data } = await api.get<{ data: Station | null }>("/v1/remote-capture/station");
  return data.data;
}

/** Open this officer's station, or give the open one a fresh code. */
export async function openStation(label?: string): Promise<Station> {
  const { data } = await api.post<{ data: Station }>("/v1/remote-capture/station", { label: label || undefined });
  return data.data;
}

export async function closeStation(id: string): Promise<void> {
  await api.post(`/v1/remote-capture/stations/${id}/close`);
}

export async function waitingRequests(stationId: string): Promise<RemoteRequest[]> {
  const { data } = await api.get<{ data: RemoteRequest[] }>(`/v1/remote-capture/stations/${stationId}/waiting`);
  return data.data;
}

export async function completeRequest(id: string, captures: RemoteCapture[], faceConfirmed: boolean): Promise<void> {
  await api.post(`/v1/remote-capture/requests/${id}/complete`, {
    face_confirmed: faceConfirmed,
    captures,
  });
}

export async function cancelRequest(id: string): Promise<void> {
  await api.post(`/v1/remote-capture/requests/${id}/cancel`);
}
