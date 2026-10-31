import { useEffect, useState } from "react";
import { Autocomplete, Box, CircularProgress, TextField, Typography } from "@mui/material";
import FormField from "../../../components/resource/FormField";
import { FieldGrid } from "../../../components/form";
import { useDistricts } from "../../districts/useDistricts";
import { listEpasByDistrict } from "../api";
import type { EpaRecord } from "../types";
import type { DistrictRecord } from "../../districts/types";

export interface DistrictEpaValue {
  district_id: string | null;
  epa_id: string | null;
}

interface DistrictEpaPickerProps {
  value: DistrictEpaValue;
  onChange: (next: DistrictEpaValue) => void;
  errors?: { district_id?: string; epa_id?: string };
  disabled?: boolean;
}

const epaCache = new Map<string, EpaRecord[]>();

/**
 * District + EPA picker for groups and dealers. Both are required; the
 * granular customary chain (TA → GVH → Village + Section) lives on
 * individual farmers, not on the group/dealer aggregate.
 *
 * Changing the district clears the EPA selection and reloads the EPAs
 * for the new district.
 */
export default function DistrictEpaPicker({
  value,
  onChange,
  errors,
  disabled,
}: DistrictEpaPickerProps) {
  const { districts, loading: districtsLoading } = useDistricts();
  const [epas, setEpas] = useState<EpaRecord[]>([]);
  const [epasLoading, setEpasLoading] = useState(false);

  // Load EPAs whenever the district changes. Process-wide cache so we
  // only hit the API once per district per session.
  useEffect(() => {
    if (!value.district_id) {
      setEpas([]);
      return;
    }
    const cached = epaCache.get(value.district_id);
    if (cached) {
      setEpas(cached);
      return;
    }
    setEpasLoading(true);
    listEpasByDistrict(value.district_id)
      .then((rows) => {
        epaCache.set(value.district_id!, rows);
        setEpas(rows);
      })
      .finally(() => setEpasLoading(false));
  }, [value.district_id]);

  return (
    <Box sx={{ display: "flex", flexDirection: "column", gap: 1.5 }}>
      <FieldGrid cols={2}>
        <FormField label="District" required error={errors?.district_id}>
          <Autocomplete<DistrictRecord>
            options={districts}
            loading={districtsLoading}
            value={districts.find((d) => d.id === value.district_id) ?? null}
            onChange={(_, opt) =>
              onChange({ district_id: opt?.id ?? null, epa_id: null })
            }
            getOptionLabel={(d) => `${d.name} (${d.code})`}
            isOptionEqualToValue={(a, b) => a.id === b.id}
            disabled={disabled}
            size="small"
            renderOption={(props, option) => (
              <li {...props} key={option.id}>
                <Box sx={{ display: "flex", flexDirection: "column", py: 0.25 }}>
                  <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                    {option.name}
                  </Typography>
                  <Typography
                    sx={{ fontSize: 11, color: "text.secondary", fontFamily: "monospace" }}
                  >
                    {option.code} · vote {option.vote_code}
                  </Typography>
                </Box>
              </li>
            )}
            renderInput={(params) => (
              <TextField
                {...params}
                hiddenLabel
                placeholder={districtsLoading ? "Loading districts…" : "Select a district"}
                error={Boolean(errors?.district_id)}
                InputProps={{
                  ...params.InputProps,
                  endAdornment: (
                    <>
                      {districtsLoading && <CircularProgress size={14} />}
                      {params.InputProps.endAdornment}
                    </>
                  ),
                }}
              />
            )}
          />
        </FormField>

        <FormField
          label="EPA"
          required
          error={errors?.epa_id}
          hint="Extension Planning Area — the Ministry of Agriculture's field unit under the district."
        >
          <Autocomplete<EpaRecord>
            options={epas}
            loading={epasLoading}
            value={epas.find((e) => e.id === value.epa_id) ?? null}
            onChange={(_, opt) =>
              onChange({ district_id: value.district_id, epa_id: opt?.id ?? null })
            }
            getOptionLabel={(e) => e.name}
            isOptionEqualToValue={(a, b) => a.id === b.id}
            disabled={disabled || !value.district_id}
            size="small"
            renderInput={(params) => (
              <TextField
                {...params}
                hiddenLabel
                placeholder={
                  !value.district_id
                    ? "Select a district first"
                    : epasLoading
                    ? "Loading EPAs…"
                    : "Select an EPA"
                }
                error={Boolean(errors?.epa_id)}
                InputProps={{
                  ...params.InputProps,
                  endAdornment: (
                    <>
                      {epasLoading && <CircularProgress size={14} />}
                      {params.InputProps.endAdornment}
                    </>
                  ),
                }}
              />
            )}
          />
        </FormField>
      </FieldGrid>
    </Box>
  );
}
