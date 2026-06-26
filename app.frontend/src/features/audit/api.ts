import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type { AuditEvent, AuditPage, SubjectSlug } from "./types";

export interface AuditListParams {
  page?: number;
  per_page?: number;
  action?: string;
  actor_id?: string;
  subject_type?: string;
  subject_id?: string;
  module?: string;
  outcome?: string;
  search?: string;
  /** ISO 8601 or `Y-m-d H:i:s`; the API parses with Carbon. */
  created_from?: string;
  created_to?: string;
}

function cleanParams(params: AuditListParams): Record<string, string | number> {
  const out: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") out[k] = v as string | number;
  });
  return out;
}

export async function listAuditEvents(params: AuditListParams = {}): Promise<AuditPage> {
  const { data } = await api.get<AuditPage>("/v1/audit-events", { params: cleanParams(params) });
  return data;
}

export async function listAuditEventsForSubject(
  type: SubjectSlug,
  id: string,
): Promise<AuditEvent[]> {
  const { data } = await api.get<{ data: AuditEvent[] }>(`/v1/audit-events/subject/${type}/${id}`);
  return data.data;
}

export interface AuditStats {
  total: number;
  success: number;
  failure: number;
  distinct_actors: number;
}

/**
 * Aggregate counts honouring the same filters as `listAuditEvents`. Drives
 * the stat strip with TRUE totals across the filtered set, not just the
 * current page.
 */
export async function getAuditStats(params: AuditListParams = {}): Promise<AuditStats> {
  const { data } = await api.get<{ data: AuditStats }>("/v1/audit-events/stats", {
    params: cleanParams(params),
  });
  return data.data;
}

/** Stream the filtered audit set as a CSV download. */
export async function exportAuditCsv(params: AuditListParams = {}): Promise<void> {
  await downloadFile(
    "/v1/audit-events/export",
    `audit-events-${todayStamp()}.csv`,
    cleanParams(params),
  );
}
