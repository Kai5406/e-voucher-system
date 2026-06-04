import { useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import { Alert, Box, Stack, TextField, Typography } from "@mui/material";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import PersonOutlineIcon from "@mui/icons-material/esm/PersonOutline";
import HandshakeIcon from "@mui/icons-material/esm/Handshake";
import EmojiPeopleIcon from "@mui/icons-material/esm/EmojiPeople";
import PowerSettingsNewIcon from "@mui/icons-material/esm/PowerSettingsNew";
import PauseCircleIcon from "@mui/icons-material/esm/PauseCircle";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell, SegmentedField } from "../../../components/form";
import { groupSchema, type GroupFormValues } from "../schema";

interface GroupFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<GroupFormValues>;
  submitLabel: string;
  onSubmit: (values: GroupFormValues) => Promise<void>;
}

export default function GroupForm({ mode, defaultValues, submitLabel, onSubmit }: GroupFormProps) {
  const navigate = useNavigate();
  const [formError, setFormError] = useState<string | null>(null);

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
      district: "",
      epa: "",
      section: "",
      leader_name: "",
      leader_national_id: "",
      leader_phone: "",
      status: "ACTIVE",
      ...defaultValues,
    },
  });

  const name = watch("name");
  const type = watch("type");
  const district = watch("district");
  const epa = watch("epa");
  const leaderName = watch("leader_name");
  const leaderPhone = watch("leader_phone");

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
            district={district}
            epa={epa}
            leaderName={leaderName}
            leaderPhone={leaderPhone}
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
          description="Administrative location — district + EPA are required, section is optional."
        >
          <FieldGrid cols={2}>
            <FormField label="District" required error={errors.district?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. Lilongwe"
                {...register("district")}
                error={Boolean(errors.district)}
              />
            </FormField>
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

        <FormSection
          icon={PersonOutlineIcon}
          title="Group leader"
          description="The community-elected representative we contact for this group."
        >
          <FieldGrid cols={2}>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Full name" required error={errors.leader_name?.message}>
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="e.g. Mary Banda"
                  {...register("leader_name")}
                  error={Boolean(errors.leader_name)}
                />
              </FormField>
            </Box>
            <FormField label="National ID" required error={errors.leader_national_id?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. AB12CD34"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("leader_national_id")}
                error={Boolean(errors.leader_national_id)}
              />
            </FormField>
            <FormField label="Phone" required error={errors.leader_phone?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. 0999000111"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("leader_phone")}
                error={Boolean(errors.leader_phone)}
              />
            </FormField>
          </FieldGrid>
        </FormSection>
      </FormShell>
    </Box>
  );
}

function GroupFormSidebar(props: {
  name: string;
  type: string;
  district: string;
  epa: string;
  leaderName: string;
  leaderPhone: string;
}) {
  const { name, type, district, epa, leaderName, leaderPhone } = props;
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
            bgcolor: "rgba(46,125,32,0.04)",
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
                width: 40,
                height: 40,
                borderRadius: 1.5,
                display: "grid",
                placeItems: "center",
                bgcolor: "rgba(46,125,32,0.12)",
                color: "primary.dark",
                flexShrink: 0,
              }}
            >
              <GroupsIcon sx={{ fontSize: 22 }} />
            </Box>
            <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
              <Typography
                sx={{
                  fontSize: 14.5,
                  fontWeight: 700,
                  color: name ? "text.primary" : "text.disabled",
                }}
              >
                {name || "Untitled group"}
              </Typography>
              <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.25 }}>
                {typeLabel}
                {(district || epa) && (
                  <>
                    {" "}
                    ·{" "}
                    {district && <Box component="span">{district}</Box>}
                    {district && epa && <Box component="span">, </Box>}
                    {epa && <Box component="span">{epa}</Box>}
                  </>
                )}
              </Typography>
            </Box>
          </Stack>
          {(leaderName || leaderPhone) && (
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
                Leader
              </Typography>
              {leaderName && (
                <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{leaderName}</Typography>
              )}
              {leaderPhone && (
                <Typography
                  sx={{ fontSize: 12, color: "text.secondary", fontFamily: "monospace" }}
                >
                  {leaderPhone}
                </Typography>
              )}
            </Box>
          )}
        </Box>
      </Box>
    </>
  );
}
