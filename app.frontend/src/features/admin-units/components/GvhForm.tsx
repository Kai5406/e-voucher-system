import { useEffect, useRef, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, TextField } from "@mui/material";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { gvhSchema, type GvhFormValues } from "../schemas";
import { useAdminDistricts, useTasOfDistrict } from "../pickers";
import { applyApiErrors } from "./applyApiErrors";

interface GvhFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<GvhFormValues>;
  submitLabel: string;
  onSubmit: (values: Omit<GvhFormValues, "district_id">) => Promise<void>;
}

export default function GvhForm({ mode, defaultValues, submitLabel, onSubmit }: GvhFormProps) {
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
  } = useForm<GvhFormValues>({
    resolver: zodResolver(gvhSchema) as Resolver<GvhFormValues>,
    defaultValues: { district_id: "", ta_id: "", code: "", name: "", ...defaultValues },
  });

  const districtId = watch("district_id");
  const { tas, loading: tasLoading } = useTasOfDistrict(districtId || null);

  // Clear TA when district changes (skip the initial mount so editing
  // doesn't wipe the preselected TA).
  const lastDistrictRef = useRef<string | null>(null);
  useEffect(() => {
    if (lastDistrictRef.current === null) { lastDistrictRef.current = districtId ?? ""; return; }
    if (lastDistrictRef.current === districtId) return;
    lastDistrictRef.current = districtId ?? "";
    setValue("ta_id", "", { shouldDirty: true });
  }, [districtId, setValue]);

  const submit = async (values: GvhFormValues) => {
    setFormError(null);
    try {
      const { district_id: _ignored, ...payload } = values;
      void _ignored;
      await onSubmit(payload);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save GVH."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/gvhs")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={GroupsIcon}
          title="Group Village Head"
          description="Customary authority within a Traditional Authority. Select the district first to narrow the TA list."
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
            <FormField label="Code" required error={errors.code?.message}>
              <TextField hiddenLabel fullWidth {...register("code")} error={Boolean(errors.code)} />
            </FormField>
            <FormField label="Name" required error={errors.name?.message}>
              <TextField hiddenLabel fullWidth {...register("name")} error={Boolean(errors.name)} />
            </FormField>
          </FieldGrid>
        </FormSection>
      </FormShell>
    </Box>
  );
}
