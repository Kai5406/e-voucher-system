import { useEffect, useState, useSyncExternalStore } from "react";
import { Autocomplete, Stack, TextField } from "@mui/material";
import { useDistricts } from "../../features/districts/useDistricts";
import { listEpasByDistrict } from "../../features/locations/api";
import type { EpaRecord } from "../../features/locations/types";
import { listGroupsIn } from "../../features/groups/api";
import type { GroupRecord } from "../../features/groups/types";

/*
 * Names of the places picked, for the filter pills. The pills show
 * "District: Balaka", not an id, and they render where the pickers are not.
 */
const names = new Map<string, string>();
const listeners = new Set<() => void>();
let version = 0;
function remember(entries: [string, string][]) {
  let changed = false;
  for (const [key, name] of entries) {
    if (names.get(key) !== name) {
      names.set(key, name);
      changed = true;
    }
  }
  if (changed) {
    version += 1;
    listeners.forEach((listener) => listener());
  }
}

/** The name of a picked place, by filter key and value, once it is known. */
export function usePlaceName(): (key: string, value: string) => string | undefined {
  useSyncExternalStore(
    (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    () => version,
  );
  return (key, value) => names.get(`${key}:${value}`);
}

/** Pill labels for the place filters, for `ActiveFilters`. */
export const PLACE_FILTER_LABELS: Record<string, string> = {
  district_id: "District",
  epa_id: "EPA",
  group_id: "FO",
  source_fo_code: "FO",
};

interface PlaceFiltersProps {
  /** The list page's filters (from `useListUrlState`). */
  value: Record<string, string>;
  onChange: (next: Record<string, string>) => void;
  /**
   * How the list names an FO. Farmers and redemptions take the group's id;
   * the beneficiary list keeps PMU's FO code.
   */
  foParam?: "group_id" | "source_fo_code";
  /** Stacked full-width, for a filter panel. Default: one row. */
  stacked?: boolean;
}

/**
 * District → EPA → FO filters for a list page.
 *
 * The picks go into the page's own filters, so the export button, which
 * already sends those filters, exports exactly the rows on screen. Picking a
 * district clears the EPA and FO under it; picking an EPA clears the FO.
 */
export default function PlaceFilters({ value, onChange, foParam = "group_id", stacked = false }: PlaceFiltersProps) {
  const { districts } = useDistricts();
  const districtId = value.district_id ?? "";
  const epaId = value.epa_id ?? "";
  const foValue = value[foParam] ?? "";

  const [epas, setEpas] = useState<EpaRecord[]>([]);
  const [fos, setFos] = useState<GroupRecord[]>([]);

  useEffect(() => remember(districts.map((d) => [`district_id:${d.id}`, d.name])), [districts]);
  useEffect(() => remember(epas.map((e) => [`epa_id:${e.id}`, e.name])), [epas]);
  useEffect(
    () =>
      remember(
        fos.flatMap((g): [string, string][] => [
          [`group_id:${g.id}`, `${g.group_code} · ${g.name}`],
          [`source_fo_code:${g.group_code}`, `${g.group_code} · ${g.name}`],
        ]),
      ),
    [fos],
  );

  useEffect(() => {
    if (!districtId) {
      setEpas([]);
      return;
    }
    let live = true;
    listEpasByDistrict(districtId)
      .then((rows) => live && setEpas(rows))
      .catch(() => live && setEpas([]));
    return () => {
      live = false;
    };
  }, [districtId]);

  useEffect(() => {
    if (!districtId) {
      setFos([]);
      return;
    }
    let live = true;
    listGroupsIn({ district_id: districtId, ...(epaId ? { epa_id: epaId } : {}) })
      .then((rows) => live && setFos(rows))
      .catch(() => live && setFos([]));
    return () => {
      live = false;
    };
  }, [districtId, epaId]);

  const set = (patch: Record<string, string>) => {
    const next = { ...value, ...patch };
    for (const key of Object.keys(next)) {
      if (!next[key]) delete next[key];
    }
    onChange(next);
  };

  const foKey = (group: GroupRecord) => (foParam === "group_id" ? group.id : group.group_code);

  return (
    <Stack direction={stacked ? "column" : "row"} gap={stacked ? 1.5 : 1} sx={{ flexWrap: "wrap", pt: stacked ? 0 : 1 }}>
      <Autocomplete
        size="small"
        sx={{ width: stacked ? "100%" : { xs: "100%", sm: 200 } }}
        options={districts}
        value={districts.find((d) => d.id === districtId) ?? null}
        getOptionLabel={(d) => d.name}
        isOptionEqualToValue={(a, b) => a.id === b.id}
        onChange={(_, d) => set({ district_id: d?.id ?? "", epa_id: "", [foParam]: "" })}
        renderInput={(params) => <TextField {...params} label="District" />}
      />
      <Autocomplete
        size="small"
        sx={{ width: stacked ? "100%" : { xs: "100%", sm: 200 } }}
        options={epas}
        disabled={!districtId}
        value={epas.find((e) => e.id === epaId) ?? null}
        getOptionLabel={(e) => e.name}
        isOptionEqualToValue={(a, b) => a.id === b.id}
        onChange={(_, e) => set({ epa_id: e?.id ?? "", [foParam]: "" })}
        renderInput={(params) => <TextField {...params} label="EPA" />}
      />
      <Autocomplete
        size="small"
        sx={{ width: stacked ? "100%" : { xs: "100%", sm: 260 } }}
        options={fos}
        disabled={!districtId}
        value={fos.find((g) => foKey(g) === foValue) ?? null}
        getOptionLabel={(g) => `${g.group_code} · ${g.name}`}
        isOptionEqualToValue={(a, b) => a.id === b.id}
        onChange={(_, g) => set({ [foParam]: g ? foKey(g) : "" })}
        renderInput={(params) => (
          <TextField {...params} label="FO" placeholder={districtId ? undefined : "Pick a district first"} />
        )}
      />
    </Stack>
  );
}
