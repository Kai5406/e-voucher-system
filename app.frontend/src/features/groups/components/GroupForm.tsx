import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import { Alert, Box, Chip, MenuItem, Stack, TextField, Typography } from "@mui/material";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import HandshakeIcon from "@mui/icons-material/esm/Handshake";
import EmojiPeopleIcon from "@mui/icons-material/esm/EmojiPeople";
import { GROUP_TYPE_LABELS } from "../types";
import type { GroupType } from "../types";
import AccountTreeIcon from "@mui/icons-material/esm/AccountTree";
import PowerSettingsNewIcon from "@mui/icons-material/esm/PowerSettingsNew";
import PauseCircleIcon from "@mui/icons-material/esm/PauseCircle";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell, SegmentedField } from "../../../components/form";
import { useDistricts } from "../../districts/useDistricts";
import DistrictEpaPicker from "../../locations/components/DistrictEpaPicker";
import { groupSchema, type GroupFormValues } from "../schema";
import { SMS_LANGUAGE_LABELS, SMS_LANGUAGES } from "../../notifications/types";

interface GroupFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<GroupFormValues>;
  submitLabel: string;
  onSubmit: (values: GroupFormValues) => Promise<void>;
}

export default function GroupForm({ mode, defaultValues, submitLabel, onSubmit }: GroupFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);
  const { districts } = useDistricts();

  const {
    register,
    control,
    handleSubmit,
    watch,
    setError,
    setValue,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<GroupFormValues>({
    resolver: zodResolver(groupSchema()) as Resolver<GroupFormValues>,
    defaultValues: {
      name: "",
      group_code: "",
      type: "CLUB",
      language: "ny",
      district_id: "",
      epa_id: "",
      status: "ACTIVE",
      ...defaultValues,
    },
  });

  const name = watch("name");
  const type = watch("type");
  const districtId = watch("district_id");
  const epaId = watch("epa_id");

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
            <FormField
              label="FO code"
              error={errors.group_code?.message}
              hint={
                mode === "create"
                  ? "As on PMU's list, e.g. BLK007. Members' voucher numbers start with it. Leave blank to have one made."
                  : "Members' voucher numbers start with this code. A code from PMU's list cannot be changed."
              }
            >
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. BLK007"
                inputProps={{ style: { textTransform: "uppercase" }, maxLength: 20 }}
                {...register("group_code")}
                error={Boolean(errors.group_code)}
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
                  options={[
                    { value: "CLUB", label: GROUP_TYPE_LABELS.CLUB, icon: EmojiPeopleIcon },
                    { value: "COOP", label: GROUP_TYPE_LABELS.COOP, icon: HandshakeIcon },
                    { value: "ASSOCIATION", label: GROUP_TYPE_LABELS.ASSOCIATION, icon: AccountTreeIcon },
                  ]}
                />
              )}
            />
            <FormField
              label="SMS language"
              required
              hint="Every member is texted in this language unless they choose their own on their record. A message with no translation yet goes out in English."
              error={errors.language?.message}
            >
              <TextField
                select
                hiddenLabel
                fullWidth
                defaultValue={defaultValues?.language ?? "ny"}
                {...register("language")}
                error={Boolean(errors.language)}
              >
                {SMS_LANGUAGES.map((code) => (
                  <MenuItem key={code} value={code}>
                    {SMS_LANGUAGE_LABELS[code]}
                  </MenuItem>
                ))}
              </TextField>
            </FormField>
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
          description="Groups are registered at District and EPA level. Each farmer's customary location (TA → GVH → Village) is recorded at registration."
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
        </FormSection>
      </FormShell>
    </Box>
  );
}

function GroupFormSidebar(props: {
  name: string;
  type: GroupType;
  district: string;
  voteCode: string | null;
}) {
  const { name, type, district, voteCode } = props;
  const typeLabel = GROUP_TYPE_LABELS[type];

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
                {district && (
                  <>
                    {" · "}
                    <Box component="span">{district}</Box>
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
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.5 }}>
              Chairperson, secretary and treasurer are designated from the group's own
              members — register the members first, then assign each office-bearer role.
            </Typography>
          </Box>
        </Box>
      </Box>
    </>
  );
}
