/**
 * Notifications module — the operator's view of everything the platform says
 * to a beneficiary or a user.
 *
 * Three surfaces, one domain:
 *   - Outbox        what is queued, retrying, or dead, and the controls for it
 *   - Delivery log  what the carrier actually did with each SMS
 *   - Templates     the wording, editable around a fixed set of variables
 */

export type MessageChannel = "SMS" | "EMAIL";

/** Mirrors App\Enums\OutboxMessageStatus. */
export type OutboxState =
  | "PENDING"
  | "SENDING"
  | "SENT"
  | "FAILED"
  | "EXHAUSTED"
  | "CANCELLED"
  | "UNREACHABLE"
  | "STALE";

/** Mirrors App\Enums\SmsDeliveryStatus — the carrier's answer, normalised. */
export type SmsDeliveryState =
  | "PENDING"
  | "SENT"
  | "DELIVERED"
  | "UNDELIVERED"
  | "FAILED"
  | "REJECTED"
  | "EXPIRED";

export type SmsLanguage = "en" | "ny" | "tum";

/** Display names for the languages a beneficiary can be texted in. */
export const SMS_LANGUAGE_LABELS: Record<SmsLanguage, string> = {
  en: "English",
  ny: "Chichewa",
  tum: "Tumbuka",
};

export const SMS_LANGUAGES: SmsLanguage[] = ["ny", "tum", "en"];

export interface OutboxMessageRecord {
  id: string;
  template_code: string;
  channel: MessageChannel | null;
  channel_label: string | null;
  language: SmsLanguage | null;
  recipient: string;
  /** The values the body is rendered from — kept instead of the prose. */
  variables: Record<string, string> | null;

  state: OutboxState;
  state_label: string;
  attempts: number;
  next_attempt_at: string | null;
  error: string | null;

  provider_message_id: string | null;
  sent_at: string | null;

  correlation_type: string | null;
  correlation_id: string | null;

  /**
   * The backend owns the state machine and reports what is allowed, so the UI
   * never has to re-implement it and drift.
   */
  can_retry: boolean;
  can_cancel: boolean;

  created_at: string;
  updated_at: string;
}

/** `show()` adds the body rendered from the *current* template. */
export interface OutboxMessageDetail extends OutboxMessageRecord {
  rendered_body: string | null;
  rendered_error: string | null;
}

export interface OutboxStats {
  total: number;
  by_state: Record<OutboxState, number>;
  /** Failed + exhausted + unreachable — the number an operator acts on. */
  needs_attention: number;
  /** Broken beneficiary records. Fixed on the farmer, not in the outbox. */
  unreachable: number;
  /** Pending + sending. */
  queued: number;
  /** Retired unsent because they were too old. A pile means SMS was off. */
  stale: number;
}

export interface SmsLogVoucherRef {
  id: string;
  voucher_code: string;
  status: string;
}

export interface SmsLogFarmerRef {
  id: string;
  farmer_code: string;
  full_name: string;
}

export interface SmsLogRecord {
  id: string;
  recipient: string;
  message: string;
  template_code: string | null;
  gateway: string;
  message_id: string | null;

  delivery_status: SmsDeliveryState | null;
  delivery_status_label: string | null;
  /** The carrier's own wording, kept for support escalations. */
  provider_status: string | null;
  status_code: number | null;
  failure_reason: string | null;
  delivered_at: string | null;

  cost: string | null;
  cost_value: number | null;
  currency: string | null;

  voucher_id: string | null;
  farmer_id: string | null;
  voucher?: SmsLogVoucherRef | null;
  farmer?: SmsLogFarmerRef | null;

  created_at: string;
}

export interface SmsLogStats {
  total: number;
  by_status: Record<SmsDeliveryState, number>;
  /** Null when nothing has been sent yet — not zero, which would read as failure. */
  delivery_rate: number | null;
}

export interface TemplateVariable {
  name: string;
  /** Ready to paste: "{farmer_name}". */
  placeholder: string;
  description: string;
  sample: string;
}

export interface MessageTemplateRecord {
  id: string;
  code: string;
  language: SmsLanguage;
  language_label: string;
  body: string;
  subject: string | null;
  is_active: boolean;
  channels: MessageChannel[];

  label: string;
  description: string | null;
  default_body: string | null;
  default_subject: string | null;
  is_default: boolean;
  in_catalog: boolean;
  variables: TemplateVariable[];

  /** Body rendered against the catalog samples, and priced. */
  preview: string;
  characters: number;
  segments: number;
  encoding: "GSM-7" | "UCS-2";

  updated_at: string;
  updated_by?: { id: string; name: string } | null;
}

export interface TriggerDef {
  code: string;
  label: string;
  description: string;
  default_body: string;
  default_subject: string | null;
  channels: MessageChannel[];
  variables: TemplateVariable[];
}

export interface TemplateCatalog {
  triggers: TriggerDef[];
  languages: { value: SmsLanguage; label: string }[];
  placeholder_syntax: string;
}

export interface TemplatePreview {
  rendered: string;
  /** Placeholders the trigger will never supply — saving is blocked on these. */
  unknown_variables: string[];
  /** Offered but unused. Not an error, but worth seeing before it ships. */
  unused_variables: string[];
  characters: number;
  segments: number;
  encoding: "GSM-7" | "UCS-2";
}

export interface TemplateSyncResult {
  created: number;
  /** Rows whose trigger has left the catalog — reported, never deleted. */
  orphaned: string[];
  total: number;
}
