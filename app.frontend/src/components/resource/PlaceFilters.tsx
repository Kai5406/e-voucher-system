import { useEffect, useState } from "react";
import { Autocomplete, Stack, TextField } from "@mui/material";
import { useDistricts } from "../../features/districts/useDistricts";
import { listEpasByDistrict } from "../../features/locations/api";
import type { EpaRecord } from "../../features/locations/types";
import { listGroupsIn } from "../../features/groups/api";
import type { GroupRecord } from "../../features/groups/types";

interface PlaceFiltersProps {
  /** The list page's filters (from `useListUrlState`). */
  value: Record<string, string>;
  onChange: (next: Record<string, string>) => void;
  /**
   * How the list names an FO. Farmers and redemptions take the group's id;
   * the beneficiary list keeps PMU's FO code.
   */
  foParam?: "group_id" | "source_fo_code";
}

/**
 * District → EPA → FO filters for a list page.
 *
 * The picks go into the page's own filters, so the export button, which
 * already sends those filters, exports exactly the rows on screen. Picking a
 * district clears the EPA and FO under it; picking an EPA clears the FO.
 */
export default function PlaceFilters({ value, onChange, foParam = "group_id" }: PlaceFiltersProps) {
  const { districts } = useDistricts();
  const districtId = value.district_id ?? "";
  const epaId = value.epa_id ?? "";
  const foValue = value[foParam] ?? "";

  const [epas, setEpas] = useState<EpaRecord[]>([]);
  const [fos, setFos] = useState<GroupRecord[]>([]);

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
    <Stack direction="row" gap={1} sx={{ flexWrap: "wrap", pt: 1 }}>
      <Autocomplete
        size="small"
        sx={{ width: { xs: "100%", sm: 200 } }}
        options={districts}
        value={districts.find((d) => d.id === districtId) ?? null}
        getOptionLabel={(d) => d.name}
        isOptionEqualToValue={(a, b) => a.id === b.id}
        onChange={(_, d) => set({ district_id: d?.id ?? "", epa_id: "", [foParam]: "" })}
        renderInput={(params) => <TextField {...params} label="District" />}
      />
      <Autocomplete
        size="small"
        sx={{ width: { xs: "100%", sm: 200 } }}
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
        sx={{ width: { xs: "100%", sm: 260 } }}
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
