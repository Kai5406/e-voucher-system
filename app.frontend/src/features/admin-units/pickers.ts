import { useEffect, useState } from "react";
import {
  listAllAdminDistricts,
  listAllEpas,
  listAllGvhs,
  listAllRegions,
  listAllTas,
} from "./api";
import type {
  AdminDistrictRecord,
  EpaRecord,
  GvhRecord,
  RegionRecord,
  TaRecord,
} from "./types";

/**
 * Lightweight, process-wide caches for parent pickers in admin-unit forms.
 * Reference data — regions, districts — never changes mid-session, so we
 * fetch once and hand the cached list to every Autocomplete. Children
 * (EPAs/TAs/GVHs) are cached per parent so switching the parent doesn't
 * refetch a list the user already saw.
 *
 * Mirrors the existing pattern in features/districts/useDistricts.ts +
 * features/locations/useLocationCascade.ts.
 */

let regionsCache: RegionRecord[] | null = null;
let regionsInflight: Promise<RegionRecord[]> | null = null;

export function useAdminRegions(): { regions: RegionRecord[]; loading: boolean } {
  const [regions, setRegions] = useState<RegionRecord[]>(regionsCache ?? []);
  const [loading, setLoading] = useState(regionsCache === null);

  useEffect(() => {
    if (regionsCache !== null) return;
    regionsInflight ??= listAllRegions().then((rows) => (regionsCache = rows));
    regionsInflight
      .then((rows) => { setRegions(rows); setLoading(false); })
      .catch(() => setLoading(false));
  }, []);

  return { regions, loading };
}

let districtsCache: AdminDistrictRecord[] | null = null;
let districtsInflight: Promise<AdminDistrictRecord[]> | null = null;

export function useAdminDistricts(): {
  districts: AdminDistrictRecord[];
  loading: boolean;
} {
  const [districts, setDistricts] = useState<AdminDistrictRecord[]>(districtsCache ?? []);
  const [loading, setLoading] = useState(districtsCache === null);

  useEffect(() => {
    if (districtsCache !== null) return;
    districtsInflight ??= listAllAdminDistricts().then((rows) => (districtsCache = rows));
    districtsInflight
      .then((rows) => { setDistricts(rows); setLoading(false); })
      .catch(() => setLoading(false));
  }, []);

  return { districts, loading };
}

const epasCache = new Map<string, EpaRecord[]>();
export function useEpasOfDistrict(districtId: string | null): { epas: EpaRecord[]; loading: boolean } {
  const [epas, setEpas] = useState<EpaRecord[]>(districtId ? epasCache.get(districtId) ?? [] : []);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!districtId) { setEpas([]); return; }
    const cached = epasCache.get(districtId);
    if (cached) { setEpas(cached); return; }
    setLoading(true);
    listAllEpas(districtId)
      .then((rows) => { epasCache.set(districtId, rows); setEpas(rows); })
      .finally(() => setLoading(false));
  }, [districtId]);

  return { epas, loading };
}

const tasCache = new Map<string, TaRecord[]>();
export function useTasOfDistrict(districtId: string | null): { tas: TaRecord[]; loading: boolean } {
  const [tas, setTas] = useState<TaRecord[]>(districtId ? tasCache.get(districtId) ?? [] : []);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!districtId) { setTas([]); return; }
    const cached = tasCache.get(districtId);
    if (cached) { setTas(cached); return; }
    setLoading(true);
    listAllTas(districtId)
      .then((rows) => { tasCache.set(districtId, rows); setTas(rows); })
      .finally(() => setLoading(false));
  }, [districtId]);

  return { tas, loading };
}

const gvhsCache = new Map<string, GvhRecord[]>();
export function useGvhsOfTa(taId: string | null): { gvhs: GvhRecord[]; loading: boolean } {
  const [gvhs, setGvhs] = useState<GvhRecord[]>(taId ? gvhsCache.get(taId) ?? [] : []);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!taId) { setGvhs([]); return; }
    const cached = gvhsCache.get(taId);
    if (cached) { setGvhs(cached); return; }
    setLoading(true);
    listAllGvhs(taId)
      .then((rows) => { gvhsCache.set(taId, rows); setGvhs(rows); })
      .finally(() => setLoading(false));
  }, [taId]);

  return { gvhs, loading };
}

/**
 * Drop the cached version of the indicated list — used after a write so the
 * next consumer re-fetches.
 */
export function invalidateAdminUnitCaches(
  scope: "regions" | "districts" | "epas" | "tas" | "gvhs",
): void {
  if (scope === "regions") { regionsCache = null; regionsInflight = null; }
  if (scope === "districts") { districtsCache = null; districtsInflight = null; }
  if (scope === "epas") epasCache.clear();
  if (scope === "tas") tasCache.clear();
  if (scope === "gvhs") gvhsCache.clear();
}
