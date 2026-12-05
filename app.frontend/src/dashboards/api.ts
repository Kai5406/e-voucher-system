import { api } from "../lib/api";

export interface Stats {
  registered_farmers: number;
  total_groups: number;
  vouchers_issued: number;
  vouchers_redeemed: number;
  redemption_rate: number;
}

export interface DistrictCount {
  district: string;
  count: number;
}

export interface StatsBreakdowns {
  /** Everybody registered, by gender (M / F). */
  farmers_by_gender?: Record<string, number>;
  /** People who have collected all or part of a voucher, by gender. */
  redeemed_by_gender?: Record<string, number>;
  voucher_status: Record<string, number>;
  voucher_types: Record<string, number>;
  groups_by_district: DistrictCount[];
  validation_status: Record<string, number>;
  allocation_status: Record<"FULL" | "PARTIAL" | "NONE", number>;
}

export async function getStats(): Promise<Stats> {
  const { data } = await api.get<{ data: Stats }>("/v1/stats");
  return data.data;
}

export async function getBreakdowns(): Promise<StatsBreakdowns> {
  const { data } = await api.get<{ data: StatsBreakdowns }>("/v1/stats/breakdowns");
  return data.data;
}

/** One district in the verification exercise. */
export interface DistrictVerification {
  district_id: string | null;
  district: string;
  /** Lines on PMU's list (excluded lines left out). */
  list_lines: number;
  /** Lines a verified person is bound to. */
  list_found: number;
  /** list_found of list_lines, in percent. */
  coverage: number;
  /** People verified in the field. */
  verified: number;
  on_list: number;
  to_check: number;
  not_on_list: number;
  fingers_complete: number;
  fingers_none: number;
  no_photo: number;
  today: number;
}

export interface VerificationSummary {
  districts: DistrictVerification[];
  totals: Omit<DistrictVerification, "district_id" | "district">;
  daily: { date: string; count: number }[];
  fingers_required: number;
}

export async function getVerificationSummary(): Promise<VerificationSummary> {
  const { data } = await api.get<{ data: VerificationSummary }>("/v1/stats/verification");
  return data.data;
}
