import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, TextField } from "@mui/material";
import AccountBalanceIcon from "@mui/icons-material/esm/AccountBalance";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { taSchema, type TaFormValues } from "../schemas";
import { useAdminDistricts } from "../pickers";
import { applyApiErrors } from "./applyApiErrors";

interface TaFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<TaFormValues>;
  submitLabel: string;
  onSubmit: (values: TaFormValues) => Promise<void>;
}

export default function TaForm({ mode, defaultValues, submitLabel, onSubmit }: TaFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const { districts, loading } = useAdminDistricts();

  const {
    register,
    handleSubmit,
    control,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<TaFormValues>({
    resolver: zodResolver(taSchema) as Resolver<TaFormValues>,
    defaultValues: { district_id: "", code: "", name: "", ...defaultValues },
  });

  const submit = async (values: TaFormValues) => {
    setFormError(null);
    try {
      await onSubmit(values);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save TA."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/tas")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={AccountBalanceIcon}
          title="Traditional Authority"
          description="Customary authority within a district. Each Traditional Authority has one or more Group Village Heads."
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
