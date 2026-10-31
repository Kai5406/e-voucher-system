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
 * Value the cascade exposes to its parent form. Used on the **farmer**
 * form to capture the full chain — district is inherited from the group
 * (passed in as `lockedDistrictId`) so the user starts at TA.
 *
 * Section is nullable — ~85% of source villages have no recorded section
 * via the section_village pivot, so the pivot lookup may return zero
 * options. The form leaves `section_id` null and shows a banner instead
 * of blocking submit.
 */
export interface LocationCascadeValue {
  district_id: string | null;
  ta_id: string | null;
  gvh_id: string | null;
  village_id: string | null;
  section_id: string | null;
}

interface LocationCascadeProps {
  value: LocationCascadeValue;
  onChange: (next: LocationCascadeValue) => void;
  errors?: {
    district_id?: string;
    ta_id?: string;
    gvh_id?: string;
    village_id?: string;
    section_id?: string;
  };
  /** Disables every field — used when the surrounding form is read-only. */
  disabled?: boolean;
  /**
   * Locks the District autocomplete (greyed out, value is inherited from
   * the parent — e.g. on the Farmer form the district comes from the
   * selected group). Set this when the parent owns the district and won't
   * persist changes from the cascade.
   */
  lockDistrict?: boolean;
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
  lockDistrict,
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
    ta_id: value.ta_id,
    gvh_id: value.gvh_id,
    village_id: value.village_id,
    section_id: value.section_id,
  });

  // Bubble cascade selection up to the parent form whenever any persisted
  // level changes (district + TA + GVH + village + section).
  useEffect(() => {
    onChange({
      district_id: selection.district_id,
      ta_id: selection.ta_id,
      gvh_id: selection.gvh_id,
      village_id: selection.village_id,
      section_id: selection.section_id,
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [
    selection.district_id,
    selection.ta_id,
    selection.gvh_id,
    selection.village_id,
    selection.section_id,
  ]);

  // When the parent form is reset (e.g. after a successful create), sync
  // the cascade selection back from props so the UI clears.
  useEffect(() => {
    if (
      value.district_id !== selection.district_id ||
      value.ta_id !== selection.ta_id ||
      value.gvh_id !== selection.gvh_id ||
      value.village_id !== selection.village_id ||
      value.section_id !== selection.section_id
    ) {
      reset({
        district_id: value.district_id,
        ta_id: value.ta_id,
        gvh_id: value.gvh_id,
        village_id: value.village_id,
        section_id: value.section_id,
      });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value.district_id, value.ta_id, value.gvh_id, value.village_id, value.section_id]);

  const villagePivotEmpty = useMemo(
    () => Boolean(selection.village_id) && sections.length === 0,
    [selection.village_id, sections.length],
  );

  return (
    <Box sx={{ display: "flex", flexDirection: "column", gap: 1.5 }}>
      <FieldGrid cols={2}>
        <FormField
          label="District"
          required
          error={errors?.district_id}
          hint={lockDistrict ? "Inherited from the group" : undefined}
        >
          <Autocomplete<DistrictRecord>
            options={districts}
            getOptionLabel={(d) => `${d.name} (${d.code})`}
            value={districts.find((d) => d.id === selection.district_id) ?? null}
            onChange={(_, opt) => {
              if (lockDistrict) return;
              setLevel("district_id", opt?.id ?? null);
            }}
            loading={districtsLoading}
            disabled={disabled || lockDistrict}
            readOnly={lockDistrict}
            size="small"
            renderInput={(params) => (
              <TextField
                {...params}
                placeholder={
                  lockDistrict && !selection.district_id
                    ? "Select a group first"
                    : "Select a district"
                }
                hiddenLabel
              />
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
              <TextField {...params} placeholder={selection.district_id ? "Select a TA" : "Select a district first"} hiddenLabel />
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
              <TextField {...params} placeholder={selection.ta_id ? "Select a GVH" : "Select a TA first"} hiddenLabel />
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
              ? "Select a GVH to load villages."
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
              <TextField {...params} placeholder={selection.gvh_id ? "Select a village" : "Select a GVH first"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>
      </FieldGrid>

      <FieldGrid cols={2}>
        <FormField label="EPA (optional)" hint="Selecting an EPA narrows the section list when the village has no linked section.">
          <Autocomplete<EpaRecord>
            options={epas}
            getOptionLabel={(e) => e.name}
            value={epas.find((e) => e.id === selection.epa_id) ?? null}
            onChange={(_, opt) => setLevel("epa_id", opt?.id ?? null)}
            disabled={disabled || !selection.district_id}
            size="small"
            renderInput={(params) => (
              <TextField {...params} placeholder={selection.district_id ? "Select an EPA" : "Select a district first"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>

        <FormField
          label="Section"
          error={errors?.section_id}
          hint={
            villagePivotEmpty
              ? "This village has no recorded section — select an EPA above to see the area's sections, or leave blank."
              : sections.length > 0
              ? `${sections.length} section${sections.length === 1 ? "" : "s"} available.`
              : "Select a village or an EPA to load sections."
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
              <TextField {...params} placeholder={sections.length ? "Select a section" : "—"} hiddenLabel />
            )}
            isOptionEqualToValue={(o, v) => o.id === v.id}
          />
        </FormField>
      </FieldGrid>

      {!isReady && !disabled && (
        <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
          District and Village are required. Section is optional when the
          village has no linked section.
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
