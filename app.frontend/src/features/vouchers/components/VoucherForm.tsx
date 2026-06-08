import { useEffect, useMemo, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Autocomplete,
  Box,
  Chip,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import PersonIcon from "@mui/icons-material/esm/Person";
import Inventory2Icon from "@mui/icons-material/esm/Inventory2";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import FormField from "../../../components/resource/FormField";
import { FormSection, FormShell } from "../../../components/form";
import { voucherSchema, type VoucherFormValues } from "../schema";
import { listFarmers } from "../../farmers/api";
import type { FarmerRecord } from "../../farmers/types";
import { listPackages } from "../../packages/api";
import type { PackageRecord } from "../../packages/types";

interface VoucherFormProps {
  defaultValues: Partial<VoucherFormValues>;
  submitLabel: string;
  onSubmit: (values: VoucherFormValues) => Promise<void>;
}

const TYPE_LABEL: Record<string, string> = {
  FERTILIZER: "Fertilizer",
  SEEDS: "Seeds",
  COMBO: "Combo",
};
const TYPE_COLOR: Record<string, "success" | "warning" | "primary"> = {
  FERTILIZER: "success",
  SEEDS: "warning",
  COMBO: "primary",
};

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((p) => p[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

export default function VoucherForm({ defaultValues, submitLabel, onSubmit }: VoucherFormProps) {
  const navigate = useNavigate();
  const [farmers, setFarmers] = useState<FarmerRecord[]>([]);
  const [packages, setPackages] = useState<PackageRecord[]>([]);
  const [formError, setFormError] = useState<string | null>(null);

  const {
    handleSubmit,
    control,
    watch,
    setError,
    formState: { isSubmitting, isDirty },
  } = useForm<VoucherFormValues>({
    resolver: zodResolver(voucherSchema()) as Resolver<VoucherFormValues>,
    defaultValues: { farmer_id: "", package_id: "", ...defaultValues },
  });

  useEffect(() => {
    void Promise.all([listFarmers(), listPackages()])
      .then(([f, p]) => {
        setFarmers(f);
        setPackages(p);
      })
      .catch(() => {
        setFarmers([]);
        setPackages([]);
      });
  }, []);

  const validatedFarmers = useMemo(
    () => farmers.filter((f) => f.validation_status === "VALIDATED"),
    [farmers],
  );
  const activePackages = useMemo(() => packages.filter((p) => p.is_active), [packages]);

  const farmerId = watch("farmer_id");
  const packageId = watch("package_id");
  const selectedFarmer = useMemo(
    () => validatedFarmers.find((f) => f.id === farmerId) ?? null,
    [validatedFarmers, farmerId],
  );
  const selectedPackage = useMemo(
    () => activePackages.find((p) => p.id === packageId) ?? null,
    [activePackages, packageId],
  );

  const submit = async (values: VoucherFormValues) => {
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
            setError(field as keyof VoucherFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not allocate the voucher.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        sidebar={<VoucherAllocationPreview farmer={selectedFarmer} pkg={selectedPackage} />}
        submitLabel={submitLabel}
        onCancel={() => navigate("/vouchers")}
        submitting={isSubmitting}
        submitDisabled={!isDirty}
        bannerHint={
          farmerId && packageId ? "Ready to allocate" : "Pick a farmer and a package"
        }
      >
        <FormSection
          icon={PersonIcon}
          title="Beneficiary"
          description="Only validated farmers can receive a voucher. Search by name, national ID, code, or group."
        >
          <Controller
            control={control}
            name="farmer_id"
            render={({ field, fieldState }) => (
              <FormField label="Farmer" hideLabel required error={fieldState.error?.message}>
                <Autocomplete<FarmerRecord, false, false, false>
                  options={validatedFarmers}
                  value={validatedFarmers.find((f) => f.id === field.value) ?? null}
                  onChange={(_, value) => field.onChange(value?.id ?? "")}
                  getOptionLabel={(option) => option.full_name}
                  isOptionEqualToValue={(opt, val) => opt.id === val.id}
                  size="small"
                  filterOptions={(options, state) => {
                    const q = state.inputValue.trim().toLowerCase();
                    if (!q) return options;
                    return options.filter(
                      (o) =>
                        o.full_name.toLowerCase().includes(q) ||
                        o.national_id.toLowerCase().includes(q) ||
                        o.farmer_code.toLowerCase().includes(q) ||
                        (o.group?.name ?? "").toLowerCase().includes(q),
                    );
                  }}
                  renderOption={(props, option) => {
                    const { key, ...rest } = props as React.HTMLAttributes<HTMLLIElement> & {
                      key: string;
                    };
                    return (
                      <Box key={key} component="li" {...rest} sx={{ display: "block !important", py: 1 }}>
                        <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                          {option.full_name}
                        </Typography>
                        <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                          <Box component="span" sx={{ fontFamily: "monospace" }}>
                            {option.farmer_code}
                          </Box>
                          {option.group?.name && <> · {option.group.name}</>}
                        </Typography>
                      </Box>
                    );
                  }}
                  renderInput={(params) => (
                    <TextField
                      {...params}
                      hiddenLabel
                      placeholder="Search name, national ID, group…"
                      error={Boolean(fieldState.error)}
                    />
                  )}
                />
              </FormField>
            )}
          />
        </FormSection>

        <FormSection
          icon={Inventory2Icon}
          title="Package"
          description="Only active packages are listed. The package determines what inputs the farmer will receive."
        >
          <Controller
            control={control}
            name="package_id"
            render={({ field, fieldState }) => (
              <FormField label="Package" hideLabel required error={fieldState.error?.message}>
                <Autocomplete<PackageRecord, false, false, false>
                  options={activePackages}
                  value={activePackages.find((p) => p.id === field.value) ?? null}
                  onChange={(_, value) => field.onChange(value?.id ?? "")}
                  getOptionLabel={(option) => option.name}
                  isOptionEqualToValue={(opt, val) => opt.id === val.id}
                  size="small"
                  renderOption={(props, option) => {
                    const { key, ...rest } = props as React.HTMLAttributes<HTMLLIElement> & {
                      key: string;
                    };
                    return (
                      <Box key={key} component="li" {...rest} sx={{ display: "block !important", py: 1 }}>
                        <Stack direction="row" justifyContent="space-between" alignItems="center" gap={1}>
                          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{option.name}</Typography>
                          <Chip
                            size="small"
                            color={TYPE_COLOR[option.type] ?? "default"}
                            label={TYPE_LABEL[option.type] ?? option.type}
                            sx={{ fontSize: 11, height: 20, fontWeight: 600 }}
                          />
                        </Stack>
                        {option.season?.name && (
                          <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.25 }}>
                            Season {option.season.name}
                          </Typography>
                        )}
                      </Box>
                    );
                  }}
                  renderInput={(params) => (
                    <TextField
                      {...params}
                      hiddenLabel
                      placeholder="Pick a package…"
                      error={Boolean(fieldState.error)}
                    />
                  )}
                />
              </FormField>
            )}
          />
        </FormSection>
      </FormShell>
    </Box>
  );
}

function VoucherAllocationPreview({
  farmer,
  pkg,
}: {
  farmer: FarmerRecord | null;
  pkg: PackageRecord | null;
}) {
  return (
    <>
      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          overflow: "hidden",
        }}
      >
        <Box
          sx={{
            px: 2.5,
            py: 1.5,
            borderBottom: 1,
            borderColor: "divider",
            bgcolor: "rgba(0,110,182,0.04)",
          }}
        >
          <Stack direction="row" alignItems="center" gap={1}>
            <ConfirmationNumberIcon sx={{ fontSize: 16, color: "text.secondary" }} />
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
              }}
            >
              Allocation preview
            </Typography>
          </Stack>
        </Box>
        <Box sx={{ p: 2.5 }}>
          {!farmer ? (
            <Typography sx={{ fontSize: 12.5, color: "text.disabled" }}>
              Pick a farmer above to see who this voucher will be issued to.
            </Typography>
          ) : (
            <Stack gap={1.25}>
              <Stack direction="row" alignItems="center" gap={1.25}>
                <Box
                  sx={{
                    width: 36,
                    height: 36,
                    borderRadius: "50%",
                    bgcolor: "rgba(0,110,182,0.12)",
                    color: "primary.dark",
                    display: "grid",
                    placeItems: "center",
                    fontSize: 12,
                    fontWeight: 700,
                    flexShrink: 0,
                  }}
                >
                  {initials(farmer.full_name)}
                </Box>
                <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                  <Typography sx={{ fontSize: 13.5, fontWeight: 700 }}>{farmer.full_name}</Typography>
                  <Typography
                    sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}
                  >
                    {farmer.farmer_code}
                  </Typography>
                </Box>
              </Stack>
              {farmer.group && (
                <Stack direction="row" alignItems="center" gap={0.5}>
                  <LocationOnIcon sx={{ fontSize: 14, color: "text.disabled" }} />
                  <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                    {farmer.group.name}
                  </Typography>
                </Stack>
              )}
            </Stack>
          )}

          {pkg && (
            <Box sx={{ mt: 2, pt: 1.5, borderTop: 1, borderColor: "divider" }}>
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
                Package
              </Typography>
              <Stack direction="row" alignItems="center" justifyContent="space-between" gap={1}>
                <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{pkg.name}</Typography>
                <Chip
                  size="small"
                  color={TYPE_COLOR[pkg.type] ?? "default"}
                  label={TYPE_LABEL[pkg.type] ?? pkg.type}
                  sx={{ fontSize: 11, height: 20, fontWeight: 600 }}
                />
              </Stack>
              {pkg.season?.name && (
                <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.25 }}>
                  Season {pkg.season.name}
                </Typography>
              )}
            </Box>
          )}

          {farmer && pkg && (
            <Box
              sx={{
                mt: 2,
                px: 1.5,
                py: 1,
                borderRadius: 1.5,
                bgcolor: "rgba(0,110,182,0.06)",
                border: 1,
                borderColor: "rgba(0,110,182,0.15)",
                display: "flex",
                alignItems: "center",
                gap: 0.75,
              }}
            >
              <CheckCircleIcon sx={{ fontSize: 16, color: "success.main" }} />
              <Typography sx={{ fontSize: 12, fontWeight: 600, color: "primary.dark" }}>
                Ready to allocate — a fresh voucher code will be generated.
              </Typography>
            </Box>
          )}
        </Box>
      </Box>
    </>
  );
}
