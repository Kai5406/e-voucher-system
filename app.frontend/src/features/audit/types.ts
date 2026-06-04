export interface AuditActor {
  id: string;
  name: string;
  email: string;
}

export interface AuditEvent {
  id: string;
  action: string;
  actor: AuditActor | null;
  subject_type: string | null;
  subject_id: string | null;
  subject_label: string | null;
  meta: Record<string, unknown> | null;
  ip: string | null;
  created_at: string | null;
}

export interface AuditPage {
  data: AuditEvent[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export type SubjectSlug = "farmer" | "voucher" | "role" | "user" | "group" | "dealer";
