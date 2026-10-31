import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, TextField } from "@mui/material";
import LocationCityIcon from "@mui/icons-material/esm/LocationCity";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { districtSchema, type DistrictFormValues } from "../schemas";
import { useAdminRegions } from "../pickers";
import { applyApiErrors } from "./applyApiErrors";

interface DistrictFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<DistrictFormValues>;
  submitLabel: string;
  onSubmit: (values: DistrictFormValues) => Promise<void>;
}

export default function DistrictForm({ mode, defaultValues, submitLabel, onSubmit }: DistrictFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const { regions, loading: regionsLoading } = useAdminRegions();

  const {
    register,
    handleSubmit,
    control,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<DistrictFormValues>({
    resolver: zodResolver(districtSchema) as Resolver<DistrictFormValues>,
    defaultValues: {
      region_id: "",
      code: "",
      vote_code: "",
      name: "",
      sort_order: 0,
      ...defaultValues,
    },
  });

  const submit = async (values: DistrictFormValues) => {
    setFormError(null);
    try {
      await onSubmit(values);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save district."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/districts")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={LocationCityIcon}
          title="District"
          description="An agricultural district within a region. Vote codes correspond to the Ministry of Finance vote line; split districts such as LLE/LLW share their parent vote."
        >
          <FieldGrid cols={2}>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Region" required error={errors.region_id?.message}>
                <Controller
                  control={control}
                  name="region_id"
                  render={({ field }) => (
                    <Autocomplete
                      options={regions}
                      getOptionLabel={(r) => `${r.name} (${r.code})`}
                      loading={regionsLoading}
                      value={regions.find((r) => r.id === field.value) ?? null}
                      onChange={(_, opt) => field.onChange(opt?.id ?? "")}
                      size="small"
                      isOptionEqualToValue={(o, v) => o.id === v.id}
                      renderInput={(params) => (
                        <TextField
                          {...params}
                          placeholder="Select a region"
                          hiddenLabel
                          error={Boolean(errors.region_id)}
                        />
                      )}
                    />
                  )}
                />
              </FormField>
            </Box>
            <FormField label="Code" required error={errors.code?.message} hint="3-letter agro code (BLK, LLE…)">
              <TextField hiddenLabel fullWidth {...register("code")} error={Boolean(errors.code)} />
            </FormField>
            <FormField label="Vote code" error={errors.vote_code?.message} hint="MoF vote line (e.g. 911).">
              <TextField hiddenLabel fullWidth {...register("vote_code")} error={Boolean(errors.vote_code)} />
            </FormField>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Name" required error={errors.name?.message}>
                <TextField hiddenLabel fullWidth {...register("name")} error={Boolean(errors.name)} />
              </FormField>
            </Box>
            <FormField label="Sort order" error={errors.sort_order?.message} hint="Lower = appears first.">
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 0, max: 9999 }}
                {...register("sort_order", { valueAsNumber: true })}
                error={Boolean(errors.sort_order)}
              />
            </FormField>
          </FieldGrid>
        </FormSection>
      </FormShell>
    </Box>
  );
}
