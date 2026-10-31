import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, TextField } from "@mui/material";
import GrassIcon from "@mui/icons-material/esm/Grass";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { epaSchema, type EpaFormValues } from "../schemas";
import { useAdminDistricts } from "../pickers";
import { applyApiErrors } from "./applyApiErrors";

interface EpaFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<EpaFormValues>;
  submitLabel: string;
  onSubmit: (values: EpaFormValues) => Promise<void>;
}

export default function EpaForm({ mode, defaultValues, submitLabel, onSubmit }: EpaFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const { districts, loading } = useAdminDistricts();

  const {
    register,
    handleSubmit,
    control,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<EpaFormValues>({
    resolver: zodResolver(epaSchema) as Resolver<EpaFormValues>,
    defaultValues: { district_id: "", code: "", name: "", ...defaultValues },
  });

  const submit = async (values: EpaFormValues) => {
    setFormError(null);
    try {
      await onSubmit(values);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save EPA."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/epas")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={GrassIcon}
          title="Extension Planning Area"
          description="Ministry of Agriculture field unit. Each EPA belongs to one district and contains one or more sections."
        >
          <FieldGrid cols={2}>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="District" required error={errors.district_id?.message}>
                <Controller
                  control={control}
                  name="district_id"
                  render={({ field }) => (
                    <Autocomplete
                      options={districts}
                      getOptionLabel={(d) => `${d.name} (${d.code})`}
                      loading={loading}
                      value={districts.find((d) => d.id === field.value) ?? null}
                      onChange={(_, opt) => field.onChange(opt?.id ?? "")}
                      size="small"
                      isOptionEqualToValue={(o, v) => o.id === v.id}
                      renderInput={(params) => (
                        <TextField
                          {...params}
                          placeholder="Select a district"
                          hiddenLabel
                          error={Boolean(errors.district_id)}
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
      </FormShell>
    </Box>
  );
}
