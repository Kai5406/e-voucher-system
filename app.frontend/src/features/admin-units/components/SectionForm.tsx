import { useEffect, useRef, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, TextField, Typography } from "@mui/material";
import AgricultureIcon from "@mui/icons-material/esm/Agriculture";
import LinkIcon from "@mui/icons-material/esm/Link";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { sectionSchema, type SectionFormValues } from "../schemas";
import { useAdminDistricts, useEpasOfDistrict } from "../pickers";
import { applyApiErrors } from "./applyApiErrors";
import { pageVillages } from "../api";
import type { VillageRecord } from "../types";

interface SectionFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<SectionFormValues>;
  /** Initial village list for the village-picker (edit mode pre-fill). */
  initialVillages?: VillageRecord[];
  submitLabel: string;
  onSubmit: (values: Omit<SectionFormValues, "district_id">) => Promise<void>;
}

export default function SectionForm({
  mode,
  defaultValues,
  initialVillages = [],
  submitLabel,
  onSubmit,
}: SectionFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const { districts, loading: districtsLoading } = useAdminDistricts();

  const {
    register,
    handleSubmit,
    control,
    setError,
    setValue,
    watch,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<SectionFormValues>({
    resolver: zodResolver(sectionSchema) as Resolver<SectionFormValues>,
    defaultValues: {
      district_id: "",
      epa_id: "",
      code: "",
      name: "",
      village_ids: [],
      ...defaultValues,
    },
  });

  const districtId = watch("district_id");
  const { epas, loading: epasLoading } = useEpasOfDistrict(districtId || null);

  // Village multi-pick — type-ahead search against the village endpoint
  // filtered by district. Villages run to ~10k rows nationally so we
  // never bulk-load them; we search-as-you-type instead.
  const [villageSearch, setVillageSearch] = useState("");
  const [villageOptions, setVillageOptions] = useState<VillageRecord[]>(initialVillages);
  const [villagesLoading, setVillagesLoading] = useState(false);

  useEffect(() => {
    if (!districtId) { setVillageOptions(initialVillages); return; }
    const query = villageSearch.trim();
    if (query.length < 2 && initialVillages.length === 0) {
      setVillageOptions(initialVillages);
      return;
    }
    setVillagesLoading(true);
    const handle = window.setTimeout(() => {
      void pageVillages({ district_id: districtId, search: query || undefined, per_page: 50 })
        .then((res) => {
          // Keep the already-selected villages visible even if they fall
          // outside the current search result.
          const merged: Record<string, VillageRecord> = Object.fromEntries(
            initialVillages.map((v) => [v.id, v]),
          );
          res.data.forEach((v) => { merged[v.id] = v; });
          setVillageOptions(Object.values(merged).sort((a, b) => a.name.localeCompare(b.name)));
        })
        .finally(() => setVillagesLoading(false));
    }, 200);
    return () => window.clearTimeout(handle);
  }, [districtId, villageSearch, initialVillages]);

  const lastDistrictRef = useRef<string | null>(null);
  useEffect(() => {
    if (lastDistrictRef.current === null) { lastDistrictRef.current = districtId ?? ""; return; }
    if (lastDistrictRef.current === districtId) return;
    lastDistrictRef.current = districtId ?? "";
    setValue("epa_id", "", { shouldDirty: true });
    setValue("village_ids", [], { shouldDirty: true });
  }, [districtId, setValue]);

  const submit = async (values: SectionFormValues) => {
    setFormError(null);
    try {
      const { district_id: _d, ...payload } = values;
      void _d;
      await onSubmit(payload);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save section."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/sections")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={AgricultureIcon}
          title="Section"
          description="The lowest agricultural extension unit. Each section belongs to one EPA; select a district to narrow the EPA list."
        >
          <FieldGrid cols={2}>
            <FormField label="District" required error={errors.district_id?.message}>
              <Controller
                control={control}
                name="district_id"
                render={({ field }) => (
                  <Autocomplete
                    options={districts}
                    getOptionLabel={(d) => `${d.name} (${d.code})`}
                    loading={districtsLoading}
                    value={districts.find((d) => d.id === field.value) ?? null}
                    onChange={(_, opt) => field.onChange(opt?.id ?? "")}
                    size="small"
                    isOptionEqualToValue={(o, v) => o.id === v.id}
                    renderInput={(params) => (
                      <TextField {...params} placeholder="Select a district" hiddenLabel error={Boolean(errors.district_id)} />
                    )}
                  />
                )}
              />
            </FormField>
            <FormField label="Extension Planning Area" required error={errors.epa_id?.message}>
              <Controller
                control={control}
                name="epa_id"
                render={({ field }) => (
                  <Autocomplete
                    options={epas}
                    getOptionLabel={(e) => e.name}
                    loading={epasLoading}
                    disabled={!districtId}
                    value={epas.find((e) => e.id === field.value) ?? null}
                    onChange={(_, opt) => field.onChange(opt?.id ?? "")}
                    size="small"
                    isOptionEqualToValue={(o, v) => o.id === v.id}
                    renderInput={(params) => (
                      <TextField
                        {...params}
                        placeholder={districtId ? "Select an EPA" : "Select a district first"}
                        hiddenLabel
                        error={Boolean(errors.epa_id)}
                      />
                    )}
                  />
                )}
              />
            </FormField>
            <FormField label="Code" required error={errors.code?.message}>
              <TextField hiddenLabel fullWidth {...register("code")} error={Boolean(errors.code)} />
            </FormField>
            <FormField label="Name" required error={errors.name?.message}>
              <TextField hiddenLabel fullWidth {...register("name")} error={Boolean(errors.name)} />
            </FormField>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={LinkIcon}
          title="Villages served"
          description="Villages in the selected district that this section serves. Type to search; the list is large."
        >
          {!districtId ? (
            <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
              Select a district above to load villages.
            </Typography>
          ) : (
            <Controller
              control={control}
              name="village_ids"
              render={({ field }) => (
                <Autocomplete
                  multiple
                  options={villageOptions}
                  getOptionLabel={(v) =>
                    `${v.name} · ${v.group_village_head?.name ?? "—"}`
                  }
                  loading={villagesLoading}
                  value={villageOptions.filter((v) => field.value?.includes(v.id))}
                  onChange={(_, opts) => field.onChange(opts.map((o) => o.id))}
                  onInputChange={(_, value) => setVillageSearch(value)}
                  filterOptions={(x) => x}
                  size="small"
                  isOptionEqualToValue={(o, v) => o.id === v.id}
                  renderInput={(params) => (
                    <TextField {...params} placeholder="Search villages by name" hiddenLabel />
                  )}
                />
              )}
            />
          )}
        </FormSection>
      </FormShell>
    </Box>
  );
}
