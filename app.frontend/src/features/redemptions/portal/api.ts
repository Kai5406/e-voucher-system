import { api } from "../../../lib/api";
import type { DealerDashboard, LookupResult } from "./types";

export async function lookupVoucherRich(code: string): Promise<LookupResult> {
  const { data } = await api.get<{ data: LookupResult }>("/v1/vouchers/lookup", {
    params: { code },
  });
  return data.data;
}

export async function getDealerDashboard(): Promise<DealerDashboard> {
  const { data } = await api.get<{ data: DealerDashboard }>("/v1/dealer/dashboard");
  return data.data;
}
