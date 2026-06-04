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
