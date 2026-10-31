import { useEffect, useRef, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, TextField, Typography } from "@mui/material";
import HomeWorkIcon from "@mui/icons-material/esm/HomeWork";
import LinkIcon from "@mui/icons-material/esm/Link";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { villageSchema, type VillageFormValues } from "../schemas";
import { listAllEpas, listAllSections } from "../api";
import {
  useAdminDistricts,
  useGvhsOfTa,
  useTasOfDistrict,
} from "../pickers";
import { applyApiErrors } from "./applyApiErrors";
import type { SectionRecord } from "../types";

interface VillageFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<VillageFormValues>;
  /** Initial section list for the section-picker (edit mode). */
  initialSections?: SectionRecord[];
  submitLabel: string;
  onSubmit: (values: Omit<VillageFormValues, "district_id" | "ta_id">) => Promise<void>;
}

export default function VillageForm({
  mode,
  defaultValues,
  initialSections = [],
  submitLabel,
  onSubmit,
}: VillageFormProps) {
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
  } = useForm<VillageFormValues>({
    resolver: zodResolver(villageSchema) as Resolver<VillageFormValues>,
    defaultValues: {
      district_id: "",
      ta_id: "",
      gvh_id: "",
      code: "",
      name: "",
      section_ids: [],
      ...defaultValues,
    },
  });

  const districtId = watch("district_id");
  const taId = watch("ta_id");
  const { tas, loading: tasLoading } = useTasOfDistrict(districtId || null);
  const { gvhs, loading: gvhsLoading } = useGvhsOfTa(taId || null);

  // Sections for the district — loaded lazily once a district is picked,
  // so the multi-pick can offer the right set.
  const [sectionOptions, setSectionOptions] = useState<SectionRecord[]>(initialSections);
  const [sectionsLoading, setSectionsLoading] = useState(false);
  useEffect(() => {
    if (!districtId) { setSectionOptions(initialSections); return; }
    setSectionsLoading(true);
    void (async () => {
      const epas = await listAllEpas(districtId);
      const lists = await Promise.all(epas.map((e) => listAllSections(e.id)));
      const merged: Record<string, SectionRecord> = Object.fromEntries(initialSections.map((s) => [s.id, s]));
      lists.flat().forEach((s) => { merged[s.id] = s; });
      setSectionOptions(Object.values(merged).sort((a, b) => a.name.localeCompare(b.name)));
      setSectionsLoading(false);
    })();
  }, [districtId, initialSections]);

  // Cascade resets — skip the initial mount so edits preserve preselected
  // parents.
  const lastDistrictRef = useRef<string | null>(null);
  useEffect(() => {
    if (lastDistrictRef.current === null) { lastDistrictRef.current = districtId ?? ""; return; }
    if (lastDistrictRef.current === districtId) return;
    lastDistrictRef.current = districtId ?? "";
    setValue("ta_id", "", { shouldDirty: true });
    setValue("gvh_id", "", { shouldDirty: true });
    setValue("section_ids", [], { shouldDirty: true });
  }, [districtId, setValue]);

  const lastTaRef = useRef<string | null>(null);
  useEffect(() => {
    if (lastTaRef.current === null) { lastTaRef.current = taId ?? ""; return; }
    if (lastTaRef.current === taId) return;
    lastTaRef.current = taId ?? "";
    setValue("gvh_id", "", { shouldDirty: true });
  }, [taId, setValue]);

  const submit = async (values: VillageFormValues) => {
    setFormError(null);
    try {
      const { district_id: _d, ta_id: _t, ...payload } = values;
      void _d; void _t;
      await onSubmit(payload);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save village."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/villages")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={HomeWorkIcon}
          title="Village"
          description="The lowest customary unit. Each village belongs to a Group Village Head. Each selection narrows the next list."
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
            <FormField label="Traditional Authority" required error={errors.ta_id?.message}>
              <Controller
                control={control}
                name="ta_id"
                render={({ field }) => (
                  <Autocomplete
                    options={tas}
                    getOptionLabel={(t) => t.name}
                    loading={tasLoading}
                    disabled={!districtId}
                    value={tas.find((t) => t.id === field.value) ?? null}
                    onChange={(_, opt) => field.onChange(opt?.id ?? "")}
                    size="small"
                    isOptionEqualToValue={(o, v) => o.id === v.id}
                    renderInput={(params) => (
                      <TextField
                        {...params}
                        placeholder={districtId ? "Select a TA" : "Select a district first"}
                        hiddenLabel
                        error={Boolean(errors.ta_id)}
                      />
                    )}
                  />
                )}
              />
            </FormField>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Group Village Head" required error={errors.gvh_id?.message}>
                <Controller
                  control={control}
                  name="gvh_id"
                  render={({ field }) => (
                    <Autocomplete
                      options={gvhs}
                      getOptionLabel={(g) => g.name}
                      loading={gvhsLoading}
                      disabled={!taId}
                      value={gvhs.find((g) => g.id === field.value) ?? null}
                      onChange={(_, opt) => field.onChange(opt?.id ?? "")}
                      size="small"
                      isOptionEqualToValue={(o, v) => o.id === v.id}
                      renderInput={(params) => (
                        <TextField
                          {...params}
                          placeholder={taId ? "Select a GVH" : "Select a TA first"}
                          hiddenLabel
                          error={Boolean(errors.gvh_id)}
                        />
                      )}
                    />
                  )}
                />
              </FormField>
            </Box>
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
          title="Sections served"
          description="Sections (under EPAs in the selected district) that serve this village. Optional; approximately 85% of villages have none recorded."
        >
          {!districtId ? (
            <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
              Select a district above to load the section list.
            </Typography>
          ) : (
            <Controller
              control={control}
              name="section_ids"
              render={({ field }) => (
                <Autocomplete
                  multiple
                  options={sectionOptions}
                  getOptionLabel={(s) => `${s.name} (${s.extension_planning_area?.name ?? "—"})`}
                  loading={sectionsLoading}
                  value={sectionOptions.filter((s) => field.value?.includes(s.id))}
                  onChange={(_, opts) => field.onChange(opts.map((o) => o.id))}
                  size="small"
                  isOptionEqualToValue={(o, v) => o.id === v.id}
                  renderInput={(params) => (
                    <TextField {...params} placeholder="Select one or more sections" hiddenLabel />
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
