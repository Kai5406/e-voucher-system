/**
 * Actor block on an audit event. `email` is nullable because the backend
 * reconstructs a placeholder actor (`name: "(deleted user)"`, `email: null`)
 * from the denormalized `actor_id` + `actor_role` columns when the underlying
 * user row has been deleted. Investigators still see the role + ID that acted.
 */
export interface AuditActor {
  id: string;
  name: string;
  email: string | null;
  role: string | null;
}

export type AuditOutcome = "success" | "failure";

/**
 * Field-level diff carried in `meta.changes` when an update is logged via
 * the backend `Auditor::logChange()` helper. One entry per changed column.
 */
export interface AuditFieldChange {
  old: unknown;
  new: unknown;
}

export interface AuditEvent {
  id: string;
  action: string;
  outcome: AuditOutcome;
  module: string | null;
  actor: AuditActor | null;
  session_id: string | null;
  subject_type: string | null;
  subject_id: string | null;
  subject_label: string | null;
  /**
   * Free-form context. When set by `Auditor::logChange()` it includes a
   * `changes: Record<field, { old, new }>` block — render as Stakeholder's
   * "old → new" table; everything else falls back to plain chips.
   */
  meta: (Record<string, unknown> & { changes?: Record<string, AuditFieldChange> }) | null;
  ip: string | null;
  user_agent: string | null;
  created_at: string | null;
}

export interface AuditPage {
  data: AuditEvent[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export type SubjectSlug = "farmer" | "voucher" | "role" | "user" | "group" | "dealer";
