import { useState } from "react";
import { useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useNavigate } from "react-router-dom";
import { Alert, Box, TextField } from "@mui/material";
import PublicIcon from "@mui/icons-material/esm/Public";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { regionSchema, type RegionFormValues } from "../schemas";
import { applyApiErrors } from "./applyApiErrors";

interface RegionFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<RegionFormValues>;
  submitLabel: string;
  onSubmit: (values: RegionFormValues) => Promise<void>;
}

export default function RegionForm({ mode, defaultValues, submitLabel, onSubmit }: RegionFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<RegionFormValues>({
    resolver: zodResolver(regionSchema) as Resolver<RegionFormValues>,
    defaultValues: { code: "", name: "", ...defaultValues },
  });

  const submit = async (values: RegionFormValues) => {
    setFormError(null);
    try {
      await onSubmit(values);
    } catch (err) {
      setFormError(applyApiErrors(err, setError, "Could not save region."));
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/admin-units/regions")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={PublicIcon}
          title="Region"
          description="Top-level administrative unit. Malawi has three regions: North, Central and South."
        >
          <FieldGrid cols={2}>
            <FormField label="Code" required error={errors.code?.message} hint="Short identifier (e.g. NTH).">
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
