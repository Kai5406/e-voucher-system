import { api } from "../../lib/api";
import type { AuditEvent, AuditPage, SubjectSlug } from "./types";

export async function listAuditEvents(params?: {
  action?: string;
  actor_id?: string;
  subject_type?: string;
  per_page?: number;
  page?: number;
}): Promise<AuditPage> {
  const { data } = await api.get<AuditPage>("/v1/audit-events", { params });
  return data;
}

export async function listAuditEventsForSubject(
  type: SubjectSlug,
  id: string,
): Promise<AuditEvent[]> {
  const { data } = await api.get<{ data: AuditEvent[] }>(`/v1/audit-events/subject/${type}/${id}`);
  return data.data;
}
