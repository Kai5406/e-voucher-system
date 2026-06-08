import { useEffect, useState } from "react";
import { listDistricts } from "./api";
import type { DistrictRecord } from "./types";

let cache: DistrictRecord[] | null = null;
let inflight: Promise<DistrictRecord[]> | null = null;

/**
 * Shared, process-wide cache of the district reference list. The data never
 * changes mid-session (28 rows seeded from CSV), so we fetch once and reuse
 * across every form/select.
 */
export function useDistricts(): {
  districts: DistrictRecord[];
  loading: boolean;
} {
  const [districts, setDistricts] = useState<DistrictRecord[]>(cache ?? []);
  const [loading, setLoading] = useState(cache === null);

  useEffect(() => {
    if (cache !== null) return;
    inflight ??= listDistricts().then((rows) => {
      cache = rows;
      return rows;
    });
    inflight
      .then((rows) => {
        setDistricts(rows);
        setLoading(false);
      })
      .catch(() => setLoading(false));
  }, []);

  return { districts, loading };
}
