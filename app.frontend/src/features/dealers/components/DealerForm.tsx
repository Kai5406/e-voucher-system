import { useEffect, useMemo, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Autocomplete,
  Box,
  Button,
  Chip,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import InfoOutlinedIcon from "@mui/icons-material/esm/InfoOutlined";
import StoreIcon from "@mui/icons-material/esm/Store";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import MyLocationIcon from "@mui/icons-material/esm/MyLocation";
import PhoneAndroidIcon from "@mui/icons-material/esm/PhoneAndroid";
import DialpadIcon from "@mui/icons-material/esm/Dialpad";
import VerifiedIcon from "@mui/icons-material/esm/Verified";
import HourglassEmptyIcon from "@mui/icons-material/esm/HourglassEmpty";
import BlockIcon from "@mui/icons-material/esm/Block";
import LinkIcon from "@mui/icons-material/esm/Link";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell, SegmentedField } from "../../../components/form";
import { dealerSchema, type DealerFormValues } from "../schema";
import { listUsers } from "../../users/api";
import { listSuppliers } from "../../suppliers/api";
import type { SupplierRecord } from "../../suppliers/types";
import type { UserRecord } from "../../users/types";
import { useDistricts } from "../../districts/useDistricts";
import DistrictEpaPicker from "../../locations/components/DistrictEpaPicker";

interface DealerFormProps {
  defaultValues: Partial<DealerFormValues>;
  submitLabel: string;
  onSubmit: (values: DealerFormValues) => Promise<void>;
}

const ACC_TONE = { PENDING: "warning", ACCREDITED: "success", REVOKED: "error" } as const;

export default function DealerForm({ defaultValues, submitLabel, onSubmit }: DealerFormProps) {
  const navigate = useNavigate();
  const [redeemerUsers, setRedeemerUsers] = useState<UserRecord[]>([]);
  const [usersLoading, setUsersLoading] = useState(true);
  const [formError, setFormError] = useState<string | null>(null);
  const [suppliers, setSuppliers] = useState<SupplierRecord[]>([]);
  const { districts } = useDistricts();

  useEffect(() => {
    listSuppliers().then(setSuppliers).catch(() => setSuppliers([]));
  }, []);

  const {
    register,
    control,
    handleSubmit,
    watch,
    setValue,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<DealerFormValues>({
    resolver: zodResolver(dealerSchema()) as Resolver<DealerFormValues>,
    defaultValues: {
      shop_name: "",
      owner_name: "",
      district_id: "",
      epa_id: "",
      device_type: "SMARTPHONE",
      accreditation_status: "PENDING",
      user_id: "",
      supplier_ids: [],
      gps_lat: "",
      gps_lng: "",
      ...defaultValues,
    },
  });

  // Browser geolocation fills the pin when the admin is standing in the shop —
  // the common case at accreditation. Typed coordinates remain the fallback
  // for a desk far from the shop.
  const [locating, setLocating] = useState(false);
  const [locateError, setLocateError] = useState<string | null>(null);
  const useMyLocation = () => {
    if (!("geolocation" in navigator)) {
      setLocateError("This browser cannot read a location.");
      return;
    }
    setLocating(true);
    setLocateError(null);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setValue("gps_lat", pos.coords.latitude.toFixed(6), { shouldDirty: true, shouldValidate: true });
        setValue("gps_lng", pos.coords.longitude.toFixed(6), { shouldDirty: true, shouldValidate: true });
        setLocating(false);
      },
      () => {
        setLocateError("Could not read a location. Type the coordinates instead.");
        setLocating(false);
      },
      { enableHighAccuracy: true, timeout: 15000 },
    );
  };

  // Linkable users = DEALER-type accounts that can actually redeem.
  //
  // Two gates, AND'd together:
  //  - user_type=DEALER → the structural "this account exists to operate a
  //    shop". Filters out internal admins/officers even when Gate::before
  //    grants them every ability.
  //  - permission=redemptions.create → ability gate; honours any role with
  //    that grant (default `dealer` role, custom `field-agent`, …).
  //
  // The backend's AgroDealerService enforces the user_type half on save,
  // but we filter the picker too so admins don't try to link an ineligible
  // user and hit a validation error.
  useEffect(() => {
    setUsersLoading(true);
    listUsers({ user_type: "DEALER", permission: "redemptions.create" })
      .then(setRedeemerUsers)
      .catch(() => setRedeemerUsers([]))
      .finally(() => setUsersLoading(false));
  }, []);

  const shopName = watch("shop_name");
  const ownerName = watch("owner_name");
  const districtId = watch("district_id");
  const epaId = watch("epa_id");
  const selectedDistrict = districts.find((d) => d.id === districtId) ?? null;
  const deviceType = watch("device_type");
  const accreditation = watch("accreditation_status");
  const userId = watch("user_id");
  const linkedUser = useMemo(
    () => redeemerUsers.find((u) => u.id === userId) ?? null,
    [redeemerUsers, userId],
  );

  const submit = async (values: DealerFormValues) => {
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
            setError(field as keyof DealerFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the dealer.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        sidebar={
          <DealerFormSidebar
            shopName={shopName}
            ownerName={ownerName}
            district={selectedDistrict ? `${selectedDistrict.name} · ${selectedDistrict.code}` : ""}
            voteCode={selectedDistrict?.vote_code ?? null}
            deviceType={deviceType}
            accreditation={accreditation}
            linkedUser={linkedUser}
          />
        }
        submitLabel={submitLabel}
        onCancel={() => navigate("/agro-dealers")}
        submitting={isSubmitting}
        submitDisabled={!isDirty && Boolean(defaultValues.shop_name)}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={StoreIcon}
          title="Selling point"
          description="The place where vouchers are redeemed, its owner, and the agro-dealer it sells for."
        >
          <FieldGrid cols={2}>
            <FormField label="Selling point name" required error={errors.shop_name?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. Lilongwe Agri Supplies"
                {...register("shop_name")}
                error={Boolean(errors.shop_name)}
              />
            </FormField>
            <FormField label="Owner name" required error={errors.owner_name?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. Patricia Phiri"
                {...register("owner_name")}
                error={Boolean(errors.owner_name)}
              />
            </FormField>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <Controller
                name="supplier_ids"
                control={control}
                render={({ field }) => (
                  <FormField
                    label="Agro-dealer"
                    error={errors.supplier_ids?.message}
                    hint="Usually one. A shared market point can sell for several."
                  >
                    <Autocomplete
                      multiple
                      options={suppliers}
                      value={suppliers.filter((s) => field.value.includes(s.id))}
                      onChange={(_, picked) => field.onChange(picked.map((s) => s.id))}
                      getOptionLabel={(s) => `${s.name} (${s.code})`}
                      isOptionEqualToValue={(a, b) => a.id === b.id}
                      renderTags={(value, getTagProps) =>
                        value.map((s, index) => (
                          <Chip size="small" label={s.code} {...getTagProps({ index })} key={s.id} />
                        ))
                      }
                      renderInput={(params) => (
                        <TextField
                          {...params}
                          hiddenLabel
                          placeholder={suppliers.length ? "Pick the agro-dealer" : "No agro-dealers yet. Add one under Agro-dealers."}
                        />
                      )}
                    />
                  </FormField>
                )}
              />
            </Box>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={LocationOnIcon}
          title="Location"
          description="Dealers are registered at District and EPA level. At redemption, this district is compared with each farmer's district to flag possible fraud."
        >
          <DistrictEpaPicker
            value={{
              district_id: districtId || null,
              epa_id: epaId || null,
            }}
            onChange={(next) => {
              setValue("district_id", next.district_id ?? "", { shouldDirty: true });
              setValue("epa_id", next.epa_id ?? "", { shouldDirty: true });
            }}
            errors={{
              district_id: errors.district_id?.message,
              epa_id: errors.epa_id?.message,
            }}
          />

          <FieldGrid>
            <FormField label="Latitude" error={errors.gps_lat?.message} hint="The shop's GPS point, e.g. -13.9626">
              <TextField
                {...register("gps_lat")}
                size="small"
                fullWidth
                placeholder="-13.962600"
                inputProps={{ inputMode: "decimal" }}
              />
            </FormField>
            <FormField label="Longitude" error={errors.gps_lng?.message} hint="e.g. 33.7741">
              <TextField
                {...register("gps_lng")}
                size="small"
                fullWidth
                placeholder="33.774100"
                inputProps={{ inputMode: "decimal" }}
              />
            </FormField>
          </FieldGrid>
          <Stack direction="row" spacing={1.5} alignItems="center" sx={{ mt: 1 }}>
            <Button
              size="small"
              variant="outlined"
              startIcon={<MyLocationIcon />}
              onClick={useMyLocation}
              disabled={locating}
            >
              {locating ? "Reading location…" : "Use my location"}
            </Button>
            {locateError && (
              <Typography sx={{ fontSize: 12, color: "error.main" }}>{locateError}</Typography>
            )}
          </Stack>
        </FormSection>

        <FormSection
          icon={VerifiedIcon}
          title="Device & accreditation"
          description="How the dealer redeems vouchers, and the dealer's current accreditation status."
        >
          <Stack spacing={2.5}>
            <Controller
              name="device_type"
              control={control}
              render={({ field }) => (
                <SegmentedField
                  label="Device type"
                  required
                  value={field.value}
                  onChange={field.onChange}
                  variant="card"
                  error={errors.device_type?.message}
                  options={[
                    {
                      value: "SMARTPHONE",
                      label: "Smartphone / Web",
                      description: "Dealer uses the web portal with internet connectivity.",
                      icon: PhoneAndroidIcon,
                    },
                    {
                      value: "USSD",
                      label: "USSD",
                      description: "Feature phone — redeems via USSD short-code.",
                      icon: DialpadIcon,
                    },
                  ]}
                />
              )}
            />
            <Controller
              name="accreditation_status"
              control={control}
              render={({ field }) => (
                <SegmentedField
                  label="Accreditation status"
                  value={field.value}
                  onChange={field.onChange}
                  error={errors.accreditation_status?.message}
                  options={[
                    { value: "PENDING", label: "Pending", icon: HourglassEmptyIcon, tone: "warning" },
                    { value: "ACCREDITED", label: "Accredited", icon: VerifiedIcon, tone: "success" },
                    { value: "REVOKED", label: "Revoked", icon: BlockIcon, tone: "error" },
                  ]}
                />
              )}
            />
          </Stack>
        </FormSection>

        <FormSection
          icon={LinkIcon}
          title="Linked user account"
          description="Connect this shop to a Dealer-type user who can redeem vouchers. Only users whose Account type is Dealer (and who hold the Redeem vouchers permission) appear here. Optional — link later if needed."
        >
          <Controller
            name="user_id"
            control={control}
            render={({ field }) => (
              <FormField
                label="Linked user"
                error={errors.user_id?.message}
                hint={
                  !usersLoading && redeemerUsers.length === 0
                    ? "No Dealer-type users with the Redeem vouchers permission yet. Create one in Users (Account type: Agro-dealer)."
                    : undefined
                }
              >
                <Autocomplete
                  options={redeemerUsers}
                  value={redeemerUsers.find((u) => u.id === field.value) ?? null}
                  onChange={(_e, value) => field.onChange(value?.id ?? "")}
                  getOptionLabel={(u) => u.name}
                  isOptionEqualToValue={(a, b) => a.id === b.id}
                  size="small"
                  loading={usersLoading}
                  noOptionsText={
                    usersLoading
                      ? "Loading…"
                      : "No Dealer-type users with the Redeem vouchers permission. Create one in Users."
                  }
                  renderOption={(props, option) => {
                    const { key, ...rest } = props as React.HTMLAttributes<HTMLLIElement> & {
                      key: string;
                    };
                    const roles = option.roles ?? [];
                    return (
                      <Box key={key} component="li" {...rest} sx={{ display: "block !important", py: 1 }}>
                        <Stack direction="row" alignItems="center" gap={1} sx={{ minWidth: 0 }}>
                          <Box sx={{ minWidth: 0, flex: 1 }}>
                            <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{option.name}</Typography>
                            <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                              {option.email}
                            </Typography>
                          </Box>
                          {roles.length > 0 && (
                            <Stack direction="row" gap={0.5} sx={{ flexWrap: "wrap", justifyContent: "flex-end" }}>
                              {roles.map((r) => (
                                <Chip
                                  key={r}
                                  size="small"
                                  label={r}
                                  sx={{
                                    height: 18,
                                    fontSize: 10,
                                    fontWeight: 600,
                                    bgcolor: "rgba(0,110,182,0.10)",
                                    color: "primary.dark",
                                    textTransform: "capitalize",
                                    "& .MuiChip-label": { px: 0.75 },
                                  }}
                                />
                              ))}
                            </Stack>
                          )}
                        </Stack>
                      </Box>
                    );
                  }}
                  renderInput={(params) => (
                    <TextField
                      {...params}
                      hiddenLabel
                      placeholder="Search by name or email…"
                      error={Boolean(errors.user_id)}
                    />
                  )}
                />
              </FormField>
            )}
          />
          {!usersLoading && redeemerUsers.length > 0 && (
            <Stack
              direction="row"
              gap={1}
              alignItems="flex-start"
              sx={{
                mt: 1.5,
                px: 1.5,
                py: 1,
                borderRadius: 1.5,
                bgcolor: "rgba(0,110,182,0.04)",
                border: 1,
                borderColor: "rgba(0,110,182,0.18)",
              }}
            >
              <InfoOutlinedIcon sx={{ fontSize: 16, color: "primary.dark", mt: 0.15, flexShrink: 0 }} />
              <Typography sx={{ fontSize: 12, color: "text.secondary", lineHeight: 1.5 }}>
                {redeemerUsers.length === 1
                  ? "1 Dealer-type user can be linked. "
                  : `${redeemerUsers.length} Dealer-type users can be linked. `}
                The picker filters by <strong>Account type: Dealer</strong> and the <strong>Redeem vouchers</strong> permission.
              </Typography>
            </Stack>
          )}
        </FormSection>
      </FormShell>
    </Box>
  );
}

function DealerFormSidebar(props: {
  shopName: string;
  ownerName: string;
  district: string;
  voteCode: string | null;
  deviceType: string;
  accreditation: string;
  linkedUser: UserRecord | null;
}) {
  const { shopName, ownerName, district, voteCode, deviceType, accreditation, linkedUser } = props;
  const accTone = ACC_TONE[accreditation as keyof typeof ACC_TONE] ?? "default";
  const accColor =
    accTone === "success" ? "success" : accTone === "warning" ? "warning" : accTone === "error" ? "error" : "default";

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
          Live preview
        </Typography>
      </Box>
      <Box sx={{ p: 2.5 }}>
        <Stack direction="row" gap={1.5} alignItems="flex-start">
          <Box
            sx={{
              width: 40,
              height: 40,
              borderRadius: 1.5,
              display: "grid",
              placeItems: "center",
              bgcolor: "rgba(0,110,182,0.12)",
              color: "primary.dark",
              flexShrink: 0,
            }}
          >
            <StoreIcon sx={{ fontSize: 22 }} />
          </Box>
          <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
            <Typography
              sx={{
                fontSize: 14.5,
                fontWeight: 700,
                color: shopName ? "text.primary" : "text.disabled",
              }}
            >
              {shopName || "Untitled shop"}
            </Typography>
            {ownerName && (
              <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.25 }}>
                Owner: {ownerName}
              </Typography>
            )}
            {district && (
              <Stack direction="row" alignItems="center" gap={0.5} sx={{ mt: 0.5 }}>
                <LocationOnIcon sx={{ fontSize: 12, color: "text.disabled" }} />
                <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                  {district}
                </Typography>
              </Stack>
            )}
          </Box>
        </Stack>
        <Stack direction="row" gap={0.75} sx={{ mt: 2, flexWrap: "wrap" }}>
          <Chip
            size="small"
            label={deviceType === "USSD" ? "USSD" : "Smartphone"}
            variant="outlined"
            sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
          />
          <Chip
            size="small"
            color={accColor}
            label={accreditation.toLowerCase()}
            sx={{ fontSize: 11, height: 22, fontWeight: 600, textTransform: "capitalize" }}
          />
          {voteCode && (
            <Chip
              size="small"
              label={`Vote ${voteCode}`}
              sx={{
                height: 22, fontSize: 11, fontWeight: 700, fontFamily: "monospace",
                bgcolor: "rgba(0,110,182,0.10)", color: "primary.dark",
              }}
            />
          )}
        </Stack>
        <Box sx={{ mt: 2, pt: 1.5, borderTop: 1, borderColor: "divider" }}>
          <Typography
            sx={{
              fontSize: 10.5,
              fontWeight: 700,
              letterSpacing: 0.5,
              textTransform: "uppercase",
              color: "text.disabled",
              mb: 0.5,
            }}
          >
            Linked user
          </Typography>
          {linkedUser ? (
            <>
              <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{linkedUser.name}</Typography>
              <Typography sx={{ fontSize: 12, color: "text.secondary" }}>{linkedUser.email}</Typography>
            </>
          ) : (
            <Typography sx={{ fontSize: 12, color: "text.disabled" }}>
              No user linked yet. The dealer cannot redeem vouchers until a user is linked.
            </Typography>
          )}
        </Box>
      </Box>
    </Box>
  );
}
