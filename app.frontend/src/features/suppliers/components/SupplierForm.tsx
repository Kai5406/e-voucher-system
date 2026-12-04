import { useEffect, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import { Alert, Autocomplete, Box, Chip, Switch, TextField, Typography } from "@mui/material";
import BusinessIcon from "@mui/icons-material/esm/Business";
import StoreIcon from "@mui/icons-material/esm/Store";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { listDealers } from "../../dealers/api";
import type { AgroDealerRecord } from "../../dealers/types";
import { supplierSchema, type SupplierFormValues } from "../schema";

interface SupplierFormProps {
  defaultValues: Partial<SupplierFormValues>;
  submitLabel: string;
  onSubmit: (values: SupplierFormValues) => Promise<void>;
}

export default function SupplierForm({ defaultValues, submitLabel, onSubmit }: SupplierFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const [points, setPoints] = useState<AgroDealerRecord[]>([]);

  useEffect(() => {
    listDealers().then(setPoints).catch(() => setPoints([]));
  }, []);

  const {
    register,
    control,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<SupplierFormValues>({
    resolver: zodResolver(supplierSchema()) as Resolver<SupplierFormValues>,
    defaultValues: { code: "", name: "", is_active: true, selling_point_ids: [], ...defaultValues },
  });

  const submit = async (values: SupplierFormValues) => {
    setFormError(null);
    try {
      await onSubmit({ ...values, code: values.code.trim().toUpperCase() });
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
        if (data?.errors) {
          Object.entries(data.errors).forEach(([field, messages]) => {
            const key = field.startsWith("selling_point_ids") ? "selling_point_ids" : field;
            setError(key as keyof SupplierFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the agro-dealer.");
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
        onCancel={() => navigate("/suppliers")}
        submitting={isSubmitting}
        submitDisabled={!isDirty && Boolean(defaultValues.code)}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={BusinessIcon}
          title="Agro-dealer"
          description="The company that gives out the inputs, for example SFFRFM."
        >
          <FieldGrid cols={2}>
            <FormField label="Code" required error={errors.code?.message} hint="Short and unique, e.g. SFFRFM">
              <TextField
                hiddenLabel
                fullWidth
                placeholder="SFFRFM"
                {...register("code")}
                inputProps={{ style: { textTransform: "uppercase" } }}
                error={Boolean(errors.code)}
              />
            </FormField>
            <FormField label="Active" hint="An inactive agro-dealer keeps its history.">
              <Controller
                name="is_active"
                control={control}
                render={({ field }) => (
                  <Switch checked={field.value} onChange={(_, checked) => field.onChange(checked)} />
                )}
              />
            </FormField>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Name" required error={errors.name?.message}>
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="Smallholder Farmers Fertilizer Revolving Fund of Malawi"
                  {...register("name")}
                  error={Boolean(errors.name)}
                />
              </FormField>
            </Box>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={StoreIcon}
          title="Selling points"
          description="The places where this agro-dealer gives out inputs. A point can sell for more than one agro-dealer."
        >
          <Controller
            name="selling_point_ids"
            control={control}
            render={({ field }) => (
              <FormField label="Selling points" error={errors.selling_point_ids?.message}>
                <Autocomplete
                  multiple
                  options={points}
                  value={points.filter((p) => field.value.includes(p.id))}
                  onChange={(_, picked) => field.onChange(picked.map((p) => p.id))}
                  getOptionLabel={(p) => `${p.shop_name} (${p.shop_code})`}
                  isOptionEqualToValue={(a, b) => a.id === b.id}
                  renderOption={(props, p) => (
                    <li {...props} key={p.id}>
                      <Box>
                        <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{p.shop_name}</Typography>
                        <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                          {p.shop_code} · {p.user?.name ?? "No user"}
                        </Typography>
                      </Box>
                    </li>
                  )}
                  renderTags={(value, getTagProps) =>
                    value.map((p, index) => (
                      <Chip size="small" label={p.shop_name} {...getTagProps({ index })} key={p.id} />
                    ))
                  }
                  renderInput={(params) => <TextField {...params} hiddenLabel placeholder="Pick selling points" />}
                />
              </FormField>
            )}
          />
        </FormSection>
      </FormShell>
    </Box>
  );
}
