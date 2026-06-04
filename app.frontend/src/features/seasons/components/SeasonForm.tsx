import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import { Alert, Box, Switch, TextField, Typography } from "@mui/material";
import CalendarMonthIcon from "@mui/icons-material/esm/CalendarMonth";
import EventIcon from "@mui/icons-material/esm/Event";
import ToggleOnIcon from "@mui/icons-material/esm/ToggleOn";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { seasonSchema, type SeasonFormValues } from "../schema";

interface SeasonFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<SeasonFormValues>;
  submitLabel: string;
  onSubmit: (values: SeasonFormValues) => Promise<void>;
}

export default function SeasonForm({ defaultValues, submitLabel, onSubmit }: SeasonFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    control,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<SeasonFormValues>({
    resolver: zodResolver(seasonSchema()) as Resolver<SeasonFormValues>,
    defaultValues: {
      name: "",
      year: new Date().getFullYear(),
      starts_at: "",
      ends_at: "",
      is_active: false,
      ...defaultValues,
    },
  });

  const submit = async (values: SeasonFormValues) => {
    setFormError(null);
    try {
      await onSubmit(values);
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        if (data?.errors) {
          Object.entries(data.errors).forEach(([field, messages]) => {
            setError(field as keyof SeasonFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the season.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        submitLabel={submitLabel}
        onCancel={() => navigate("/seasons")}
        submitting={isSubmitting}
        submitDisabled={!isDirty && Boolean(defaultValues.name)}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={CalendarMonthIcon}
          title="Season identity"
          description="Programme cycle — typically a Malawi agricultural year like 2025/26."
        >
          <FieldGrid cols={2}>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Season name" required error={errors.name?.message} hint="e.g. 2025/26">
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="e.g. 2025/26"
                  {...register("name")}
                  error={Boolean(errors.name)}
                />
              </FormField>
            </Box>
            <FormField label="Year" required error={errors.year?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 2020, max: 2100 }}
                {...register("year", { valueAsNumber: true })}
                error={Boolean(errors.year)}
              />
            </FormField>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={EventIcon}
          title="Period"
          description="When the season runs. Optional — useful for reporting and voucher expiry windows."
        >
          <FieldGrid cols={2}>
            <FormField label="Starts at" error={errors.starts_at?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="date"
                {...register("starts_at")}
                error={Boolean(errors.starts_at)}
              />
            </FormField>
            <FormField label="Ends at" error={errors.ends_at?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="date"
                {...register("ends_at")}
                error={Boolean(errors.ends_at)}
              />
            </FormField>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={ToggleOnIcon}
          title="Activation"
          description="Only one season can be active at a time. Activating this season will deactivate any other."
        >
          <Controller
            control={control}
            name="is_active"
            render={({ field }) => (
              <Box
                sx={{
                  display: "flex",
                  alignItems: "center",
                  justifyContent: "space-between",
                  gap: 1.5,
                  px: 2,
                  py: 1.5,
                  borderRadius: 1.5,
                  border: 1,
                  borderColor: field.value ? "rgba(46,125,32,0.30)" : "divider",
                  bgcolor: field.value ? "rgba(46,125,32,0.05)" : "background.paper",
                }}
              >
                <Box sx={{ minWidth: 0 }}>
                  <Typography
                    sx={{
                      fontSize: 13.5,
                      fontWeight: 700,
                      color: field.value ? "primary.dark" : "text.primary",
                    }}
                  >
                    {field.value ? "Active season" : "Inactive"}
                  </Typography>
                  <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.25 }}>
                    {field.value
                      ? "Vouchers can be allocated against this season."
                      : "Vouchers cannot be allocated until you activate it."}
                  </Typography>
                </Box>
                <Switch
                  checked={Boolean(field.value)}
                  onChange={(_, value) => field.onChange(value)}
                  color="primary"
                />
              </Box>
            )}
          />
        </FormSection>
      </FormShell>
    </Box>
  );
}
