import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
import type {
  HandOverResult,
  RedemptionRecord,
  VerificationMethod,
  VerificationPolicy,
} from "./types";
import type { VoucherRecord } from "../vouchers/types";

export interface RedemptionPayload {
  voucher_id: string;
  /** Package item ids to hand over now. Omitted = everything still outstanding. */
  items?: string[];
  collected_by?: "FARMER" | "GROUP_LEADER";
  collected_by_farmer_id?: string;
  /**
   * How the person collecting was proved. Required — the server refuses a
   * hand-over that does not say, because a voucher number stopped being a
   * password the day sequential numbers became possible.
   */
  verification_method: VerificationMethod;
  /** From `verify/identity`; what anchors a fingerprint claim to a real server event. */
  verification_ticket_id?: string;
  verification_offline?: boolean;
  verification_score?: number;
  verification_finger?: string;
  /** Required for an override, where it is the whole point of the record. */
  verification_note?: string;
  agro_dealer_id?: string;
  channel?: "WEB" | "USSD" | "APP";
  notes?: string;
  gps_lat?: number;
  gps_lng?: number;
}

export async function listRedemptions(): Promise<RedemptionRecord[]> {
  const { data } = await api.get<{ data: RedemptionRecord[] }>("/v1/redemptions", {
    params: { all: 1 },
  });
  return data.data;
}

export interface RedemptionPageParams {
  page?: number;
  per_page?: number;
  search?: string;
  channel?: string;
  agro_dealer_id?: string;
  district_id?: string;
  epa_id?: string;
  /** The member's FO. */
  group_id?: string;
  sort?: string;
}

export interface RedemptionPage {
  data: RedemptionRecord[];
  meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export async function exportRedemptionsCsv(
  params: Omit<RedemptionPageParams, "page" | "per_page"> = {},
): Promise<void> {
  await downloadFile("/v1/redemptions/export", `redemptions-${todayStamp()}.csv`, params);
}

export async function pageRedemptions(params: RedemptionPageParams = {}): Promise<RedemptionPage> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v as string | number;
  });
  const { data } = await api.get<RedemptionPage>("/v1/redemptions", { params: cleaned });
  return data;
}

export async function lookupVoucher(code: string): Promise<VoucherRecord> {
  const { data } = await api.get<{ data: VoucherRecord }>("/v1/vouchers/lookup", {
    params: { code },
  });
  return data.data;
}

export async function redeemVoucher(payload: RedemptionPayload): Promise<HandOverResult> {
  const { data } = await api.post<{ data: HandOverResult }>("/v1/redemptions", payload);
  return data.data;
}

export interface VerificationPolicyState {
  policy: VerificationPolicy;
  policy_label: string;
  policy_description: string;
  accepted_methods: VerificationMethod[];
  options: { value: VerificationPolicy; label: string; description: string }[];
  biometric_coverage: {
    enrolled: number;
    validated: number;
    percent: number;
    uncovered: number;
  };
  /**
   * Validated beneficiaries with no finger on file. Tightening the policy
   * while this is above zero pushes every one of them onto the override path,
   * which is one dealer's word instead of a document — so the number is shown
   * before the choice, not after.
   */
  tightening_would_exclude: number;
  /** Whether a hand-over must quote the member's secret PIN. */
  pin_required: boolean;
  /**
   * Whether both members of a shared voucher number must be at the counter
   * and checked before either is served. On unless the office turned it off.
   */
  pairs_together?: boolean;
}

export async function getVerificationPolicy(): Promise<VerificationPolicyState> {
  const { data } = await api.get<{ data: VerificationPolicyState }>(
    "/v1/redemptions/verification-policy",
  );
  return data.data;
}

export async function setPinRequired(required: boolean): Promise<VerificationPolicyState> {
  const { data } = await api.put<{ data: VerificationPolicyState }>("/v1/redemptions/pin-required", {
    required,
  });
  return data.data;
}

export async function setPairsTogether(together: boolean): Promise<VerificationPolicyState> {
  const { data } = await api.put<{ data: VerificationPolicyState }>("/v1/redemptions/pairs-together", {
    together,
  });
  return data.data;
}

export async function setVerificationPolicy(
  policy: VerificationPolicy,
  note: string,
): Promise<VerificationPolicyState> {
  const { data } = await api.put<{ data: VerificationPolicyState }>(
    "/v1/redemptions/verification-policy",
    { policy, note },
  );
  return data.data;
}
