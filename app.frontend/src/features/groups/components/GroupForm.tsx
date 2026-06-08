import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Autocomplete,
  Box,
  Chip,
  CircularProgress,
  Stack,
  TextField,
  Typography,
  type SvgIconProps,
} from "@mui/material";
import type { ComponentType } from "react";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import HandshakeIcon from "@mui/icons-material/esm/Handshake";
import EmojiPeopleIcon from "@mui/icons-material/esm/EmojiPeople";
import PowerSettingsNewIcon from "@mui/icons-material/esm/PowerSettingsNew";
import PauseCircleIcon from "@mui/icons-material/esm/PauseCircle";
import AssignmentIndIcon from "@mui/icons-material/esm/AssignmentInd";
import EditNoteIcon from "@mui/icons-material/esm/EditNote";
import AccountBalanceWalletIcon from "@mui/icons-material/esm/AccountBalanceWallet";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell, SegmentedField } from "../../../components/form";
import { useDistricts } from "../../districts/useDistricts";
import { groupSchema, type GroupFormValues } from "../schema";

interface GroupFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<GroupFormValues>;
  submitLabel: string;
  onSubmit: (values: GroupFormValues) => Promise<void>;
}

type OfficeRole = "chairperson" | "secretary" | "treasurer";

const OFFICE_BEARERS: Array<{
  role: OfficeRole;
  title: string;
  description: string;
  icon: ComponentType<SvgIconProps>;
}> = [
  {
    role: "chairperson",
    title: "Chairperson",
    description: "Elected leader who represents the group in dealings with extension officers.",
    icon: AssignmentIndIcon,
  },
  {
    role: "secretary",
    title: "Secretary",
    description: "Keeps the group's records, attendance, and meeting minutes.",
    icon: EditNoteIcon,
  },
  {
    role: "treasurer",
    title: "Treasurer",
    description: "Manages contributions and any group savings or revolving funds.",
    icon: AccountBalanceWalletIcon,
  },
];

export default function GroupForm({ mode, defaultValues, submitLabel, onSubmit }: GroupFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const { districts, loading: loadingDistricts } = useDistricts();

  const {
    register,
    control,
    handleSubmit,
    watch,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<GroupFormValues>({
    resolver: zodResolver(groupSchema()) as Resolver<GroupFormValues>,
    defaultValues: {
      name: "",
      type: "CLUB",
      district_id: "",
      epa: "",
      section: "",
      chairperson_name: "", chairperson_national_id: "", chairperson_phone: "", chairperson_biometric_ref: "",
      secretary_name: "", secretary_national_id: "", secretary_phone: "", secretary_biometric_ref: "",
      treasurer_name: "", treasurer_national_id: "", treasurer_phone: "", treasurer_biometric_ref: "",
      status: "ACTIVE",
      ...defaultValues,
    },
  });

  const name = watch("name");
  const type = watch("type");
  const districtId = watch("district_id");
  const epa = watch("epa");
  const chairName = watch("chairperson_name");
  const secretaryName = watch("secretary_name");
  const treasurerName = watch("treasurer_name");

  const selectedDistrict = districts.find((d) => d.id === districtId) ?? null;

  const submit = async (values: GroupFormValues) => {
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
            setError(field as keyof GroupFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the group.");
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
          <GroupFormSidebar
            name={name}
            type={type}
            district={selectedDistrict ? `${selectedDistrict.name} · ${selectedDistrict.code}` : ""}
            voteCode={selectedDistrict?.vote_code ?? null}
            epa={epa}
            chairperson={chairName}
            secretary={secretaryName}
            treasurer={treasurerName}
          />
        }
        submitLabel={submitLabel}
        onCancel={() => navigate("/groups")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={GroupsIcon}
          title="Group identity"
          description="The name and type that this farmer group will be known by."
        >
          <FieldGrid cols={2}>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Group name" required error={errors.name?.message}>
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="e.g. Chimwemwe Club"
                  {...register("name")}
                  error={Boolean(errors.name)}
                />
              </FormField>
            </Box>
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
                  options={[
                    { value: "CLUB", label: "Club", icon: EmojiPeopleIcon },
                    { value: "COOP", label: "Cooperative", icon: HandshakeIcon },
                  ]}
                />
              )}
            />
            <Controller
              name="status"
              control={control}
              render={({ field }) => (
                <SegmentedField
                  label="Status"
                  value={field.value}
                  onChange={field.onChange}
                  error={errors.status?.message}
                  options={[
                    { value: "ACTIVE", label: "Active", icon: PowerSettingsNewIcon, tone: "success" },
                    { value: "SUSPENDED", label: "Suspended", icon: PauseCircleIcon, tone: "warning" },
                  ]}
                />
              )}
            />
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={LocationOnIcon}
          title="Location"
          description="District comes from the Ministry of Finance reference list — vote code is carried automatically. EPA + section sit inside the district."
        >
          <FieldGrid cols={2}>
            <Controller
              name="district_id"
              control={control}
              render={({ field }) => (
                <FormField label="District" required error={errors.district_id?.message}>
                  <Autocomplete
                    options={districts}
                    loading={loadingDistricts}
                    value={districts.find((d) => d.id === field.value) ?? null}
                    onChange={(_e, value) => field.onChange(value?.id ?? "")}
                    getOptionLabel={(d) => d.name}
                    isOptionEqualToValue={(a, b) => a.id === b.id}
                    renderOption={(props, option) => (
                      <li {...props} key={option.id}>
                        <Box sx={{ display: "flex", flexDirection: "column", py: 0.25 }}>
                          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                            {option.name}
                          </Typography>
                          <Typography
                            sx={{ fontSize: 11, color: "text.secondary", fontFamily: "monospace" }}
                          >
                            {option.code} · vote {option.vote_code}
                          </Typography>
                        </Box>
                      </li>
                    )}
                    renderInput={(params) => (
                      <TextField
                        {...params}
                        hiddenLabel
                        placeholder={loadingDistricts ? "Loading districts…" : "Pick a district"}
                        error={Boolean(errors.district_id)}
                        InputProps={{
                          ...params.InputProps,
                          endAdornment: (
                            <>
                              {loadingDistricts && <CircularProgress size={14} />}
                              {params.InputProps.endAdornment}
                            </>
                          ),
                        }}
                      />
                    )}
                  />
                </FormField>
              )}
            />
            <FormField label="EPA" required error={errors.epa?.message} hint="Extension Planning Area">
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. Area 18"
                {...register("epa")}
                error={Boolean(errors.epa)}
              />
            </FormField>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Section" error={errors.section?.message}>
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="Optional — e.g. Kawale"
                  {...register("section")}
                  error={Boolean(errors.section)}
                />
              </FormField>
            </Box>
          </FieldGrid>
        </FormSection>

        {OFFICE_BEARERS.map(({ role, title, description, icon }) => (
          <FormSection key={role} icon={icon} title={title} description={description}>
            <FieldGrid cols={2}>
              <Box sx={{ gridColumn: { md: "1 / -1" } }}>
                <FormField
                  label="Full name"
                  required
                  error={errors[`${role}_name` as const]?.message}
                >
                  <TextField
                    hiddenLabel
                    fullWidth
                    placeholder="e.g. Mary Banda"
                    {...register(`${role}_name` as const)}
                    error={Boolean(errors[`${role}_name` as const])}
                  />
                </FormField>
              </Box>
              <FormField
                label="National ID"
                required
                error={errors[`${role}_national_id` as const]?.message}
              >
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="e.g. AB12CD34"
                  InputProps={{ sx: { fontFamily: "monospace" } }}
                  {...register(`${role}_national_id` as const)}
                  error={Boolean(errors[`${role}_national_id` as const])}
                />
              </FormField>
              <FormField
                label="Phone"
                required
                error={errors[`${role}_phone` as const]?.message}
              >
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="e.g. 0999000111"
                  InputProps={{ sx: { fontFamily: "monospace" } }}
                  {...register(`${role}_phone` as const)}
                  error={Boolean(errors[`${role}_phone` as const])}
                />
              </FormField>
              <Box sx={{ gridColumn: { md: "1 / -1" } }}>
                <FormField
                  label="Biometric reference"
                  hint="Optional today — capture pipeline still being chosen."
                  error={errors[`${role}_biometric_ref` as const]?.message}
                >
                  <TextField
                    hiddenLabel
                    fullWidth
                    placeholder="Identifier from biometric device (optional)"
                    InputProps={{ sx: { fontFamily: "monospace" } }}
                    {...register(`${role}_biometric_ref` as const)}
                    error={Boolean(errors[`${role}_biometric_ref` as const])}
                  />
                </FormField>
              </Box>
            </FieldGrid>
          </FormSection>
        ))}
      </FormShell>
    </Box>
  );
}

function GroupFormSidebar(props: {
  name: string;
  type: string;
  district: string;
  voteCode: string | null;
  epa: string;
  chairperson: string;
  secretary: string;
  treasurer: string;
}) {
  const { name, type, district, voteCode, epa, chairperson, secretary, treasurer } = props;
  const typeLabel = type === "COOP" ? "Cooperative" : "Club";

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
                width: 40, height: 40, borderRadius: 1.5,
                display: "grid", placeItems: "center",
                bgcolor: "rgba(0,110,182,0.12)", color: "primary.dark", flexShrink: 0,
              }}
            >
              <GroupsIcon sx={{ fontSize: 22 }} />
            </Box>
            <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
              <Typography
                sx={{ fontSize: 14.5, fontWeight: 700, color: name ? "text.primary" : "text.disabled" }}
              >
                {name || "Untitled group"}
              </Typography>
              <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.25 }}>
                {typeLabel}
                {(district || epa) && (
                  <>
                    {" · "}
                    {district && <Box component="span">{district}</Box>}
                    {district && epa && <Box component="span">, </Box>}
                    {epa && <Box component="span">{epa}</Box>}
                  </>
                )}
              </Typography>
              {voteCode && (
                <Chip
                  size="small"
                  label={`Vote ${voteCode}`}
                  sx={{
                    mt: 0.75, height: 20, fontSize: 10.5, fontWeight: 700, letterSpacing: 0.4,
                    fontFamily: "monospace",
                    bgcolor: "rgba(0,110,182,0.10)", color: "primary.dark",
                  }}
                />
              )}
            </Box>
          </Stack>

          <Box sx={{ mt: 2, pt: 1.5, borderTop: 1, borderColor: "divider" }}>
            <Typography
              sx={{
                fontSize: 10.5, fontWeight: 700, letterSpacing: 0.5,
                textTransform: "uppercase", color: "text.disabled", mb: 0.75,
              }}
            >
              Office-bearers
            </Typography>
            <Stack gap={0.75}>
              <BearerLine label="Chairperson" name={chairperson} />
              <BearerLine label="Secretary" name={secretary} />
              <BearerLine label="Treasurer" name={treasurer} />
            </Stack>
          </Box>
        </Box>
      </Box>
    </>
  );
}

function BearerLine({ label, name }: { label: string; name: string }) {
  return (
    <Stack direction="row" justifyContent="space-between" alignItems="baseline" gap={1}>
      <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontWeight: 600 }}>
        {label}
      </Typography>
      <Typography
        sx={{
          fontSize: 12.5,
          fontWeight: 600,
          color: name ? "text.primary" : "text.disabled",
          fontStyle: name ? "normal" : "italic",
          textAlign: "right",
        }}
      >
        {name || "—"}
      </Typography>
    </Stack>
  );
}
