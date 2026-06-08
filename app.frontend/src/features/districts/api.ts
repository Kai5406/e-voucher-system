import { api } from "../../lib/api";
import type { DistrictRecord } from "./types";

/**
 * Districts are seeded reference data — the same 28 rows for every install.
 * One-shot fetch; cached at the hook layer.
 */
export async function listDistricts(): Promise<DistrictRecord[]> {
  const { data } = await api.get<{ data: DistrictRecord[] }>("/v1/districts");
  return data.data;
}
