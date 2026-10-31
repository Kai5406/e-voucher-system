import { useEffect, useMemo, useState } from "react";
import { Controller, useFieldArray, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Autocomplete,
  Box,
  Button,
  Chip,
  IconButton,
  Stack,
  Switch,
  TextField,
  Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/esm/Add";
import DeleteIcon from "@mui/icons-material/esm/Delete";
import Inventory2Icon from "@mui/icons-material/esm/Inventory2";
import ListAltIcon from "@mui/icons-material/esm/ListAlt";
import GrainIcon from "@mui/icons-material/esm/Grain";
import SpaIcon from "@mui/icons-material/esm/Spa";
import LocalFloristIcon from "@mui/icons-material/esm/LocalFlorist";
import PestControlIcon from "@mui/icons-material/esm/PestControl";
import { PACKAGE_AXES, PACKAGE_TYPE_LABELS, PACKAGE_TYPE_TONES, describeCovers } from "../types";
import type { PackageAxis, PackageType } from "../types";
import FormField from "../../../components/resource/FormField";
import { FormSection, FormShell, SegmentedField } from "../../../components/form";
import { packageSchema, type PackageFormValues } from "../schema";
import { listSeasons } from "../../seasons/api";
import type { SeasonRecord } from "../../seasons/types";

interface PackageFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<PackageFormValues>;
  submitLabel: string;
  onSubmit: (values: PackageFormValues) => Promise<void>;
  /**
   * True once a voucher has been issued against this package. The inputs are
   * then what farmers were promised and what redemptions record — the server
   * refuses to change them, so the form does not offer to.
   */
  itemsFrozen?: boolean;
}

export default function PackageForm({
  defaultValues,
  submitLabel,
  onSubmit,
  itemsFrozen = false,
}: PackageFormProps) {
  const navigate = useNavigate();
  const [seasons, setSeasons] = useState<SeasonRecord[]>([]);
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    control,
    watch,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<PackageFormValues>({
    resolver: zodResolver(packageSchema()) as Resolver<PackageFormValues>,
    defaultValues: {
      season_id: "",
      name: "",
      type: "FERTILIZER",
      covers: ["FERTILIZER", "SEEDS"],
      is_active: true,
      allows_partial_redemption: false,
      items: [{ input_name: "", unit: "kg", quantity: 0 }],
      ...defaultValues,
    },
  });

  const { fields, append, remove } = useFieldArray({ control, name: "items" });

  useEffect(() => {
    listSeasons()
      .then(setSeasons)
      .catch(() => setSeasons([]));
  }, []);

  const name = watch("name");
  const type = watch("type");
  const covers = watch("covers");
  const seasonId = watch("season_id");
  const items = watch("items");
  const selectedSeason = useMemo(
    () => seasons.find((s) => s.id === seasonId) ?? null,
    [seasons, seasonId],
  );

  const submit = async (values: PackageFormValues) => {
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
            setError(field as keyof PackageFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the package.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        sidebar={<PackageFormSidebar name={name} type={type} covers={covers} season={selectedSeason} items={items} />}
        submitLabel={submitLabel}
        onCancel={() => navigate("/packages")}
        submitting={isSubmitting}
        submitDisabled={!isDirty && Boolean(defaultValues.name)}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={Inventory2Icon}
          title="Package"
          description="A bundle of agricultural inputs farmers can redeem with a voucher."
        >
          <Stack spacing={2}>
            <Controller
              name="season_id"
              control={control}
              render={({ field }) => (
                <FormField label="Season" required error={errors.season_id?.message}>
                  <Autocomplete
                    options={seasons}
                    value={seasons.find((s) => s.id === field.value) ?? null}
                    onChange={(_e, value) => field.onChange(value?.id ?? "")}
                    getOptionLabel={(s) => `${s.name}`}
                    isOptionEqualToValue={(a, b) => a.id === b.id}
                    size="small"
                    renderOption={(props, option) => {
                      const { key, ...rest } = props as React.HTMLAttributes<HTMLLIElement> & {
                        key: string;
                      };
                      return (
                        <Box
                          key={key}
                          component="li"
                          {...rest}
                          sx={{ display: "flex !important", alignItems: "center", gap: 1, py: 1 }}
                        >
                          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{option.name}</Typography>
                          <Typography sx={{ fontSize: 11.5, color: "text.disabled" }}>
                            {option.year}
                          </Typography>
                          {option.is_active && (
                            <Chip
                              size="small"
                              color="success"
                              label="Active"
                              sx={{ height: 18, fontSize: 10, fontWeight: 700 }}
                            />
                          )}
                        </Box>
                      );
                    }}
                    renderInput={(params) => (
                      <TextField
                        {...params}
                        hiddenLabel
                        placeholder="Select a season…"
                        error={Boolean(errors.season_id)}
                      />
                    )}
                  />
                </FormField>
              )}
            />
            <FormField label="Package name" required error={errors.name?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. Maize Starter Pack"
                {...register("name")}
                error={Boolean(errors.name)}
              />
            </FormField>
            <Controller
              name="type"
              control={control}
              render={({ field }) => (
                <SegmentedField
                  label="Type"
                  required
                  value={field.value}
                  onChange={field.onChange}
                  error={errors.type?.message}
                  disabled={itemsFrozen}
                  hint={
                    itemsFrozen
                      ? "Vouchers have been issued against this package, so its type cannot change."
                      : "A farmer may hold one live voucher per type per season. A combo fills two or three at once."
                  }
                  options={[
                    { value: "FERTILIZER", label: PACKAGE_TYPE_LABELS.FERTILIZER, icon: GrainIcon, tone: "success" },
                    { value: "SEEDS", label: PACKAGE_TYPE_LABELS.SEEDS, icon: LocalFloristIcon, tone: "warning" },
                    { value: "PESTICIDES", label: PACKAGE_TYPE_LABELS.PESTICIDES, icon: PestControlIcon, tone: "error" },
                    { value: "COMBO", label: PACKAGE_TYPE_LABELS.COMBO, icon: SpaIcon, tone: "primary" },
                  ]}
                />
              )}
            />
            {type === "COMBO" && (
              <Controller
                name="covers"
                control={control}
                render={({ field }) => (
                  <FormField
                    label="This combo covers"
                    required
                    hint={
                      itemsFrozen
                        ? "Cannot be changed: vouchers have been issued against this package."
                        : "Tick every entitlement this package fills. A farmer holding it cannot be issued those separately."
                    }
                    error={errors.covers?.message}
                  >
                    <Stack direction="row" sx={{ flexWrap: "wrap", gap: 1 }}>
                      {PACKAGE_AXES.map((axis) => {
                        const on = field.value.includes(axis);
                        return (
                          <Chip
                            key={axis}
                            label={PACKAGE_TYPE_LABELS[axis]}
                            color={on ? PACKAGE_TYPE_TONES[axis] : "default"}
                            variant={on ? "filled" : "outlined"}
                            disabled={itemsFrozen}
                            onClick={() =>
                              field.onChange(
                                on ? field.value.filter((a) => a !== axis) : [...field.value, axis],
                              )
                            }
                            sx={{ fontWeight: 600 }}
                          />
                        );
                      })}
                    </Stack>
                  </FormField>
                )}
              />
            )}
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
                    borderColor: field.value ? "rgba(0,110,182,0.30)" : "divider",
                    bgcolor: field.value ? "rgba(0,110,182,0.05)" : "background.paper",
                  }}
                >
                  <Box>
                    <Typography
                      sx={{
                        fontSize: 13.5,
                        fontWeight: 700,
                        color: field.value ? "primary.dark" : "text.primary",
                      }}
                    >
                      {field.value ? "Available for allocation" : "Hidden"}
                    </Typography>
                    <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.25 }}>
                      {field.value
                        ? "Officers can issue vouchers from this package."
                        : "Hidden from voucher allocation, kept for reporting."}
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
            <Controller
              control={control}
              name="allows_partial_redemption"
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
                    borderColor: field.value ? "rgba(0,110,182,0.30)" : "divider",
                    bgcolor: field.value ? "rgba(0,110,182,0.05)" : "background.paper",
                  }}
                >
                  <Box>
                    <Typography
                      sx={{
                        fontSize: 13.5,
                        fontWeight: 700,
                        color: field.value ? "primary.dark" : "text.primary",
                      }}
                    >
                      {field.value ? "Can be collected over several visits" : "Collected in one visit"}
                    </Typography>
                    <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.25 }}>
                      {field.value
                        ? "A farmer can take one input now and the rest later. Each visit is recorded, and the farmer is texted what is still owed."
                        : "Every input is handed over at once. The dealer cannot hand over part of the package."}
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
          </Stack>
        </FormSection>

        <FormSection
          icon={ListAltIcon}
          title="Inputs in this package"
          description="What dealers physically hand over to a farmer when a voucher is redeemed."
        >
          {itemsFrozen && (
            <Alert severity="info" sx={{ mb: 1.5, fontSize: 12.5 }}>
              Vouchers have been issued against this package, so its inputs cannot change — they are
              what farmers were promised and what redemptions record. Create a new package for a
              different set of inputs.
            </Alert>
          )}
          {errors.items?.message && (
            <Typography sx={{ fontSize: 12.5, color: "error.main", mb: 1 }}>
              {errors.items.message}
            </Typography>
          )}
          <Stack spacing={1.25}>
            {fields.map((field, index) => (
              <Box
                key={field.id}
                sx={{
                  display: "grid",
                  gridTemplateColumns: { xs: "1fr", sm: "minmax(0, 1fr) 90px 110px 36px" },
                  gap: 1,
                  alignItems: "start",
                  px: 1.25,
                  py: 1.25,
                  borderRadius: 1.5,
                  border: 1,
                  borderColor: "divider",
                  bgcolor: "rgba(0,110,182,0.025)",
                }}
              >
                <TextField
                  size="small"
                  hiddenLabel
                  placeholder="Input name (e.g. NPK 23-21-0)"
                  fullWidth
                  {...register(`items.${index}.input_name` as const)}
                  disabled={itemsFrozen}
                  error={Boolean(errors.items?.[index]?.input_name)}
                  helperText={errors.items?.[index]?.input_name?.message}
                />
                <TextField
                  size="small"
                  hiddenLabel
                  placeholder="Unit"
                  fullWidth
                  {...register(`items.${index}.unit` as const)}
                  disabled={itemsFrozen}
                  error={Boolean(errors.items?.[index]?.unit)}
                  helperText={errors.items?.[index]?.unit?.message}
                />
                <TextField
                  size="small"
                  hiddenLabel
                  type="number"
                  placeholder="Qty"
                  fullWidth
                  inputProps={{ step: 0.01, min: 0 }}
                  {...register(`items.${index}.quantity` as const, { valueAsNumber: true })}
                  disabled={itemsFrozen}
                  error={Boolean(errors.items?.[index]?.quantity)}
                  helperText={errors.items?.[index]?.quantity?.message}
                />
                <IconButton
                  aria-label="Remove input"
                  size="small"
                  color="error"
                  disabled={fields.length === 1 || itemsFrozen}
                  onClick={() => remove(index)}
                  sx={{ mt: 0.5 }}
                >
                  <DeleteIcon sx={{ fontSize: 18 }} />
                </IconButton>
              </Box>
            ))}
          </Stack>
          <Button
            type="button"
            size="small"
            variant="outlined"
            color="inherit"
            startIcon={<AddIcon sx={{ fontSize: 16 }} />}
            onClick={() => append({ input_name: "", unit: "kg", quantity: 0 })}
            disabled={itemsFrozen}
            sx={{ mt: 1.5 }}
          >
            Add input
          </Button>
        </FormSection>
      </FormShell>
    </Box>
  );
}

function PackageFormSidebar(props: {
  name: string;
  type: PackageType;
  covers: PackageAxis[];
  season: SeasonRecord | null;
  items: { input_name?: string; unit?: string; quantity?: number }[] | undefined;
}) {
  const { name, type, covers, season, items } = props;
  const validItems = (items ?? []).filter((i) => i.input_name && (i.quantity ?? 0) > 0);

  const meta = { label: PACKAGE_TYPE_LABELS[type], tone: PACKAGE_TYPE_TONES[type] };
  const chipColor = meta.tone;

  return (
    <Box
      sx={{
        borderRadius: 2,
        border: 1,
        borderColor: "divider",
        bgcolor: "background.paper",
        overflow: "hidden",
      }}
    >
      <Box sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider", bgcolor: "rgba(0,110,182,0.04)" }}>
        <Typography
          sx={{
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
          }}
        >
          Receipt preview
        </Typography>
      </Box>
      <Box sx={{ p: 2.5 }}>
        <Stack gap={1.25}>
          <Box sx={{ lineHeight: 1.3 }}>
            <Typography
              sx={{
                fontSize: 14.5,
                fontWeight: 700,
                color: name ? "text.primary" : "text.disabled",
              }}
            >
              {name || "Untitled package"}
            </Typography>
            {season && (
              <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.25 }}>
                Season {season.name} · {season.year}
              </Typography>
            )}
          </Box>
          <Chip
            size="small"
            color={chipColor}
            label={type === "COMBO" && covers.length > 0 ? `${meta.label} · ${describeCovers(covers)}` : meta.label}
            sx={{ fontWeight: 600, alignSelf: "flex-start" }}
          />

          <Box sx={{ mt: 1, pt: 1.5, borderTop: 1, borderColor: "divider" }}>
            <Typography
              sx={{
                fontSize: 10.5,
                fontWeight: 700,
                letterSpacing: 0.5,
                textTransform: "uppercase",
                color: "text.disabled",
                mb: 0.75,
              }}
            >
              Inputs ({validItems.length})
            </Typography>
            {validItems.length === 0 ? (
              <Typography sx={{ fontSize: 12, color: "text.disabled" }}>
                Add at least one input to make this package issuable.
              </Typography>
            ) : (
              <Stack spacing={0.5}>
                {validItems.map((item, i) => (
                  <Stack key={i} direction="row" justifyContent="space-between" sx={{ fontSize: 12.5 }}>
                    <Box component="span" sx={{ color: "text.primary", fontWeight: 500 }}>
                      {item.input_name}
                    </Box>
                    <Box
                      component="span"
                      sx={{ color: "primary.dark", fontWeight: 700, fontVariantNumeric: "tabular-nums" }}
                    >
                      {item.quantity} {item.unit}
                    </Box>
                  </Stack>
                ))}
              </Stack>
            )}
          </Box>
        </Stack>
      </Box>
    </Box>
  );
}
