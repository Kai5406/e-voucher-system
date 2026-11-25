import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type {
  MessageTemplateRecord,
  OutboxMessageDetail,
  SmsLanguage,
  OutboxMessageRecord,
  OutboxStats,
  SmsLogRecord,
  SmsLogStats,
  TemplateCatalog,
  TemplatePreview,
  TemplateSyncResult,
} from "./types";

export interface PageMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface Paged<T> {
  data: T[];
  meta: PageMeta;
}

/** Drop empty values so the query string stays readable in the network tab. */
function clean(params: object): Record<string, string | number> {
  const out: Record<string, string | number> = {};
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== "") {
      out[key] = value as string | number;
    }
  });
  return out;
}

// ── Outbox ──────────────────────────────────────────────────────────────

export interface OutboxParams {
  page?: number;
  per_page?: number;
  search?: string;
  state?: string;
  channel?: string;
  template_code?: string;
  correlation_type?: string;
  correlation_id?: string;
  from?: string;
  to?: string;
  /** Only what needs a human: failed + exhausted. */
  problems?: 1;
  sort?: string;
}

export async function pageOutbox(params: OutboxParams = {}): Promise<Paged<OutboxMessageRecord>> {
  const { data } = await api.get<Paged<OutboxMessageRecord>>("/v1/outbox", {
    params: clean(params),
  });
  return data;
}

export async function getOutboxStats(
  params: Omit<OutboxParams, "page" | "per_page"> = {},
): Promise<OutboxStats> {
  const { data } = await api.get<{ data: OutboxStats }>("/v1/outbox/stats", {
    params: clean(params),
  });
  return data.data;
}

export async function getOutboxMessage(id: string): Promise<OutboxMessageDetail> {
  const { data } = await api.get<{ data: OutboxMessageDetail }>(`/v1/outbox/${id}`);
  return data.data;
}

export async function retryOutboxMessage(id: string): Promise<string> {
  const { data } = await api.post<{ message: string }>(`/v1/outbox/${id}/retry`);
  return data.message;
}

export async function resendOutboxMessage(id: string): Promise<string> {
  const { data } = await api.post<{ message: string }>(`/v1/outbox/${id}/resend`);
  return data.message;
}

export async function cancelOutboxMessage(id: string, reason?: string): Promise<string> {
  const { data } = await api.post<{ message: string }>(`/v1/outbox/${id}/cancel`, { reason });
  return data.message;
}

/** Re-queue everything currently failed or exhausted — post-outage recovery. */
export async function retryAllFailed(): Promise<{ message: string; requeued: number }> {
  const { data } = await api.post<{ message: string; data: { requeued: number } }>(
    "/v1/outbox/retry-failed",
  );
  return { message: data.message, requeued: data.data.requeued };
}

export async function exportOutboxCsv(
  params: Omit<OutboxParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/outbox/export", `outbox-${todayStamp()}.csv`, clean(params));
}

// ── Delivery log ────────────────────────────────────────────────────────

export interface SmsLogParams {
  page?: number;
  per_page?: number;
  search?: string;
  delivery_status?: string;
  template_code?: string;
  gateway?: string;
  from?: string;
  to?: string;
  sort?: string;
}

export async function pageSmsLogs(params: SmsLogParams = {}): Promise<Paged<SmsLogRecord>> {
  const { data } = await api.get<Paged<SmsLogRecord>>("/v1/sms-logs", { params: clean(params) });
  return data;
}

export async function getSmsLogStats(
  params: Omit<SmsLogParams, "page" | "per_page"> = {},
): Promise<SmsLogStats> {
  const { data } = await api.get<{ data: SmsLogStats }>("/v1/sms-logs/stats", {
    params: clean(params),
  });
  return data.data;
}

export async function getSmsLog(id: string): Promise<SmsLogRecord> {
  const { data } = await api.get<{ data: SmsLogRecord }>(`/v1/sms-logs/${id}`);
  return data.data;
}

/** Queue a fresh copy of a message the carrier could not deliver. */
export async function resendSmsLog(id: string): Promise<string> {
  const { data } = await api.post<{ message: string }>(`/v1/sms-logs/${id}/resend`);
  return data.message;
}

export async function exportSmsLogsCsv(
  params: Omit<SmsLogParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/sms-logs/export", `sms-log-${todayStamp()}.csv`, clean(params));
}

// ── Templates ───────────────────────────────────────────────────────────

export async function listMessageTemplates(params: {
  code?: string;
  language?: string;
} = {}): Promise<MessageTemplateRecord[]> {
  const { data } = await api.get<{ data: MessageTemplateRecord[] }>("/v1/message-templates", {
    params: clean(params),
  });
  return data.data;
}

/**
 * The trigger catalog. Fetched separately from the templates so the builder can
 * render a variable palette even for a language that has no row yet.
 */
export async function getTemplateCatalog(): Promise<TemplateCatalog> {
  const { data } = await api.get<{ data: TemplateCatalog }>("/v1/message-templates/catalog");
  return data.data;
}

export async function getMessageTemplate(id: string): Promise<MessageTemplateRecord> {
  const { data } = await api.get<{ data: MessageTemplateRecord }>(`/v1/message-templates/${id}`);
  return data.data;
}

export interface TemplateUpdatePayload {
  body: string;
  subject?: string | null;
  is_active?: boolean;
}

export async function updateMessageTemplate(
  id: string,
  payload: TemplateUpdatePayload,
): Promise<MessageTemplateRecord> {
  const { data } = await api.put<{ data: MessageTemplateRecord }>(
    `/v1/message-templates/${id}`,
    payload,
  );
  return data.data;
}

/**
 * Start a translation of a trigger. The new row is prefilled with the English
 * wording and switched off until the translator turns it on.
 */
export async function createTranslation(
  code: string,
  language: SmsLanguage,
): Promise<MessageTemplateRecord> {
  const { data } = await api.post<{ data: MessageTemplateRecord }>("/v1/message-templates", {
    code,
    language,
  });
  return data.data;
}

export async function resetMessageTemplate(id: string): Promise<MessageTemplateRecord> {
  const { data } = await api.post<{ data: MessageTemplateRecord }>(
    `/v1/message-templates/${id}/reset`,
  );
  return data.data;
}

/** Render a draft against the catalog samples and price it, without saving. */
export async function previewMessageTemplate(
  code: string,
  body: string,
): Promise<TemplatePreview> {
  const { data } = await api.post<{ data: TemplatePreview }>("/v1/message-templates/preview", {
    code,
    body,
  });
  return data.data;
}

export async function syncMessageTemplates(): Promise<TemplateSyncResult> {
  const { data } = await api.post<{ data: TemplateSyncResult }>("/v1/message-templates/sync");
  return data.data;
}

export interface PinDisplay {
  show_pins: boolean;
  gateway: string;
  /** Only the log driver honours the switch. */
  applies: boolean;
}

/** Whether this office's SMS log shows PINs instead of dots. */
export async function getPinDisplay(): Promise<PinDisplay> {
  const { data } = await api.get<{ data: PinDisplay }>("/v1/sms-logs/pin-display");
  return data.data;
}

export async function setPinDisplay(showPins: boolean): Promise<PinDisplay> {
  const { data } = await api.put<{ data: PinDisplay }>("/v1/sms-logs/pin-display", { show_pins: showPins });
  return data.data;
}
