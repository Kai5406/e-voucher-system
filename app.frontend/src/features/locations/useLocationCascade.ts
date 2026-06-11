import { useCallback, useEffect, useMemo, useState } from "react";
import {
  listEpasByDistrict,
  listGvhsByTa,
  listSectionsByEpa,
  listSectionsForVillage,
  listTasByDistrict,
  listVillagesByGvh,
} from "./api";
import type {
  EpaRecord,
  GvhRecord,
  SectionRecord,
  TaRecord,
  VillageRecord,
} from "./types";

/**
 * Shared selection state for the cascade. Pick a district first; everything
 * below resets if you change a higher level. `section_id` is independent
 * — it's the agricultural-extension leaf (a sibling chain of TA/GVH/Village)
 * but a village often anchors which sections are relevant.
 */
export interface CascadeSelection {
  district_id: string | null;
  ta_id: string | null;
  gvh_id: string | null;
  village_id: string | null;
  epa_id: string | null;
  section_id: string | null;
}

const EMPTY_SELECTION: CascadeSelection = {
  district_id: null,
  ta_id: null,
  gvh_id: null,
  village_id: null,
  epa_id: null,
  section_id: null,
};

/**
 * Per-level fetch cache, keyed by parent id. Reused across hook instances
 * — once a district's EPAs are fetched, every subsequent form sees them
 * instantly. Cleared by hand (refresh) when reference data needs reloading
 * during a long-lived session — almost never needed.
 */
const epaCache = new Map<string, EpaRecord[]>();
const taCache = new Map<string, TaRecord[]>();
const gvhCache = new Map<string, GvhRecord[]>();
const villageCache = new Map<string, VillageRecord[]>();
const sectionCache = new Map<string, SectionRecord[]>();
const sectionsForVillageCache = new Map<string, SectionRecord[]>();

async function load<T>(
  key: string,
  cache: Map<string, T[]>,
  loader: (k: string) => Promise<T[]>,
): Promise<T[]> {
  const cached = cache.get(key);
  if (cached) return cached;
  const rows = await loader(key);
  cache.set(key, rows);
  return rows;
}

/**
 * Drive the District → (EPA/TA) → GVH → Village → Section cascade. Returns
 * the available choices at each level (lazily fetched) and the current
 * selection. `setLevel` resets every dependent below it; village changes
 * also re-filter the section list via the section_village pivot so the
 * dropdown shows only the sections that actually serve the picked village.
 */
export function useLocationCascade(initial: Partial<CascadeSelection> = {}) {
  const [selection, setSelection] = useState<CascadeSelection>({
    ...EMPTY_SELECTION,
    ...initial,
  });

  const [epas, setEpas] = useState<EpaRecord[]>([]);
  const [tas, setTas] = useState<TaRecord[]>([]);
  const [gvhs, setGvhs] = useState<GvhRecord[]>([]);
  const [villages, setVillages] = useState<VillageRecord[]>([]);
  const [sections, setSections] = useState<SectionRecord[]>([]);

  // District → EPAs + TAs (siblings under district).
  useEffect(() => {
    const districtId = selection.district_id;
    if (!districtId) {
      setEpas([]);
      setTas([]);
      return;
    }
    void load(districtId, epaCache, listEpasByDistrict).then(setEpas);
    void load(districtId, taCache, listTasByDistrict).then(setTas);
  }, [selection.district_id]);

  // TA → GVHs
  useEffect(() => {
    const taId = selection.ta_id;
    if (!taId) {
      setGvhs([]);
      return;
    }
    void load(taId, gvhCache, listGvhsByTa).then(setGvhs);
  }, [selection.ta_id]);

  // GVH → villages
  useEffect(() => {
    const gvhId = selection.gvh_id;
    if (!gvhId) {
      setVillages([]);
      return;
    }
    void load(gvhId, villageCache, listVillagesByGvh).then(setVillages);
  }, [selection.gvh_id]);

  // Section list: prefer the village pivot when a village is selected
  // (small, accurate list). Otherwise fall back to all sections of the
  // selected EPA. If neither is picked, sections is empty.
  useEffect(() => {
    if (selection.village_id) {
      void load(selection.village_id, sectionsForVillageCache, listSectionsForVillage)
        .then(setSections);
      return;
    }
    if (selection.epa_id) {
      void load(selection.epa_id, sectionCache, listSectionsByEpa).then(setSections);
      return;
    }
    setSections([]);
  }, [selection.village_id, selection.epa_id]);

  /**
   * Set one field and cascade-clear every dependent below it. Order matters:
   * changing district nukes TA/GVH/Village/EPA/Section; changing TA nukes
   * GVH/Village; changing EPA nukes Section.
   */
  const setLevel = useCallback(
    <K extends keyof CascadeSelection>(key: K, value: CascadeSelection[K]) => {
      setSelection((prev) => {
        const next: CascadeSelection = { ...prev, [key]: value };
        if (key === "district_id") {
          next.ta_id = null;
          next.gvh_id = null;
          next.village_id = null;
          next.epa_id = null;
          next.section_id = null;
        } else if (key === "ta_id") {
          next.gvh_id = null;
          next.village_id = null;
        } else if (key === "gvh_id") {
          next.village_id = null;
        } else if (key === "village_id") {
          // Village change re-narrows the section dropdown via pivot.
          next.section_id = null;
        } else if (key === "epa_id") {
          next.section_id = null;
        }
        return next;
      });
    },
    [],
  );

  const reset = useCallback((next: Partial<CascadeSelection> = {}) => {
    setSelection({ ...EMPTY_SELECTION, ...next });
  }, []);

  // Convenience derived booleans for the UI.
  const isReady = useMemo(
    () => Boolean(selection.district_id && selection.village_id),
    [selection.district_id, selection.village_id],
  );

  return {
    selection,
    setLevel,
    reset,
    epas,
    tas,
    gvhs,
    villages,
    sections,
    isReady,
  };
}
