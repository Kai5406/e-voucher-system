import { useEffect, useMemo } from "react";
import {
  Autocomplete,
  Box,
  CircularProgress,
  TextField,
  Typography,
} from "@mui/material";
import FormField from "../../../components/resource/FormField";
import { FieldGrid } from "../../../components/form";
import { useDistricts } from "../../districts/useDistricts";
import { useLocationCascade } from "../useLocationCascade";
import type {
  EpaRecord,
  GvhRecord,
  SectionRecord,
  TaRecord,
  VillageRecord,
} from "../types";
import type { DistrictRecord } from "../../districts/types";

/**
 * Value the cascade exposes to its parent form. Section is nullable —
 * ~85% of source villages have no recorded section, so the pivot lookup
 * may return zero options. The form leaves section_id null and shows a
 * banner instead of blocking submit.
 */
export interface LocationCascadeValue {
  district_id: string | null;
  village_id: string | null;
  section_id: string | null;
}

interface LocationCascadeProps {
  value: LocationCascadeValue;
  onChange: (next: LocationCascadeValue) => void;
  errors?: {
    district_id?: string;
    village_id?: string;
    section_id?: string;
  };
  /** Disables every field — used when the surrounding form is read-only. */
  disabled?: boolean;
}

/**
 * Cascading dropdown for the admin hierarchy. The user picks
 *   District → TA → GVH → Village → (auto-suggests) Section
 *
 * Section is filtered through the section_village pivot once a village is
 * picked. If the pivot is empty, the dropdown falls back to all sections
 * of whatever EPA the form has implicitly picked (currently none — we
 * keep the section field empty in that case and surface the gap below).
 *
 * All fields use MUI Autocomplete (type-ahead) — necessary at the village
 * level where individual GVHs hold dozens of villages and the full district
 * holds thousands.
 */
export default function LocationCascade({
  value,
  onChange,
  errors,
  disabled,
}: LocationCascadeProps) {
  const { districts, loading: districtsLoading } = useDistricts();
  const {
    selection,
    setLevel,
    reset,
    epas,
    tas,
    gvhs,
    villages,
    sections,
    isReady,
  } = useLocationCascade({
    district_id: value.district_id,
    village_id: value.village_id,
    section_id: value.section_id,
  });

  // Bubble cascade selection up to the parent form whenever district,
  // village, or section changes — those are the three the form persists.
  useEffect(() => {
    onChange({
      district_id: selection.district_id,
      village_id: selection.village_id,
      section_id: selection.section_id,
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selection.district_id, selection.village_id, selection.section_id]);

  // When the parent form is reset (e.g. after a successful create), sync
  // the cascade selection back from props so the UI clears.
  useEffect(() => {
    if (
      value.district_id !== selection.district_id ||
      value.village_id !== selection.village_id ||
      value.section_id !== selection.section_id
    ) {
      reset({
        district_id: value.district_id,
        village_id: value.village_id,
        section_id: value.section_id,
      });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value.district_id, value.village_id, value.section_id]);

  const villagePivotEmpty = useMemo(
    () => Boolean(selection.village_id) && sections.length === 0,
    [selection.village_id, sections.length],
  );

  return (
    <Box sx={{ display: "flex", flexDirection: "column", gap: 1.5 }}>
      <FieldGrid cols={2}>
        <FormField label="District" required error={errors?.district_id}>
          <Autocomplete<DistrictRecord>
            options={districts}
            getOptionLabel={(d) => `${d.name} (${d.code})`}
            value={districts.find((d) => d.id === selection.district_id) ?? null}
            onChange={(_, opt) => setLevel("district_id", opt?.id ?? null)}
            loading={districtsLoading}
            disabled={disabled}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder="Pick a district" hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>

        <FormField label="Traditional Authority (TA)">
          <Autocomplete<TaRecord>
            options={tas}
            getOptionLabel={(t) => t.name}
            value={tas.find((t) => t.id === selection.ta_id) ?? null}
            onChange={(_, opt) => setLevel("ta_id", opt?.id ?? null)}
            disabled={disabled || !selection.district_id}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder={selection.district_id ? "Pick a TA" : "Pick a district first"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>
      </FieldGrid>

      <FieldGrid cols={2}>
        <FormField label="Group Village Head (GVH)">
          <Autocomplete<GvhRecord>
            options={gvhs}
            getOptionLabel={(g) => g.name}
            value={gvhs.find((g) => g.id === selection.gvh_id) ?? null}
            onChange={(_, opt) => setLevel("gvh_id", opt?.id ?? null)}
            disabled={disabled || !selection.ta_id}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder={selection.ta_id ? "Pick a GVH" : "Pick a TA first"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>

        <FormField
          label="Village"
          required
          error={errors?.village_id}
          hint={
            !selection.gvh_id
              ? "Pick a GVH to load villages."
              : `${villages.length} village${villages.length === 1 ? "" : "s"} in this GVH.`
          }
        >
          <Autocomplete<VillageRecord>
            options={villages}
            getOptionLabel={(v) => v.name}
            value={villages.find((v) => v.id === selection.village_id) ?? null}
            onChange={(_, opt) => setLevel("village_id", opt?.id ?? null)}
            disabled={disabled || !selection.gvh_id}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder={selection.gvh_id ? "Pick a village" : "Pick a GVH first"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>
      </FieldGrid>

      <FieldGrid cols={2}>
        <FormField label="EPA (optional)" hint="Picking an EPA narrows the section list when the village has no pivot row.">
          <Autocomplete<EpaRecord>
            options={epas}
            getOptionLabel={(e) => e.name}
            value={epas.find((e) => e.id === selection.epa_id) ?? null}
            onChange={(_, opt) => setLevel("epa_id", opt?.id ?? null)}
            disabled={disabled || !selection.district_id}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder={selection.district_id ? "Pick an EPA" : "Pick a district first"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>

        <FormField
          label="Section"
          error={errors?.section_id}
          hint={
            villagePivotEmpty
              ? "This village has no recorded section — pick an EPA above to see the area's sections, or leave blank."
              : sections.length > 0
              ? `${sections.length} section${sections.length === 1 ? "" : "s"} available.`
              : "Pick a village or an EPA to load sections."
          }
        >
          <Autocomplete<SectionRecord>
            options={sections}
            getOptionLabel={(s) => s.name}
            value={sections.find((s) => s.id === selection.section_id) ?? null}
            onChange={(_, opt) => setLevel("section_id", opt?.id ?? null)}
            disabled={disabled || sections.length === 0}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder={sections.length ? "Pick a section" : "—"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>
      </FieldGrid>

      {!isReady && !disabled && (
        <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
          District and Village are required. Section is optional when the
          village has no recorded pivot row.
        </Typography>
      )}

      {districtsLoading && (
        <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
          <CircularProgress size={14} />
          <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
            Loading districts…
          </Typography>
        </Box>
      )}
    </Box>
  );
}
