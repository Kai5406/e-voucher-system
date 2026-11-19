import { api } from "../../../lib/api";
import type { DealerDashboard, LookupResult } from "./types";

/**
 * `shopId` is only sent by someone who picks the shop at the counter (the
 * system admin). A dealer's own shop comes from their account.
 */
export async function lookupVoucherRich(code: string, shopId?: string | null): Promise<LookupResult> {
  const { data } = await api.get<{ data: LookupResult }>("/v1/vouchers/lookup", {
    params: { code, ...(shopId ? { agro_dealer_id: shopId } : {}) },
  });
  return data.data;
}

export async function getDealerDashboard(shopId?: string | null): Promise<DealerDashboard> {
  const { data } = await api.get<{ data: DealerDashboard }>("/v1/dealer/dashboard", {
    params: shopId ? { agro_dealer_id: shopId } : undefined,
  });
  return data.data;
}
