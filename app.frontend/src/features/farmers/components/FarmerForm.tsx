import { useEffect, useMemo, useRef, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Autocomplete,
  Box,
  MenuItem,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import BadgeIcon from "@mui/icons-material/esm/Badge";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import VerifiedIcon from "@mui/icons-material/esm/Verified";
import AssessmentIcon from "@mui/icons-material/esm/Assessment";
import LightbulbOutlinedIcon from "@mui/icons-material/esm/LightbulbOutlined";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import MaleIcon from "@mui/icons-material/esm/Male";
import FemaleIcon from "@mui/icons-material/esm/Female";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell, SegmentedField } from "../../../components/form";
import { farmerSchema, type FarmerFormValues } from "../schema";
import { listGroups } from "../../groups/api";
import type { GroupRecord } from "../../groups/types";
import { SMS_LANGUAGE_LABELS, SMS_LANGUAGES } from "../../notifications/types";
import LocationCascade from "../../locations/components/LocationCascade";

interface FarmerFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<FarmerFormValues>;
  submitLabel: string;
  onSubmit: (values: FarmerFormValues) => Promise<void>;
}

export default function FarmerForm({ mode, defaultValues, submitLabel, onSubmit }: FarmerFormProps) {
  const navigate = useNavigate();
  const [groups, setGroups] = useState<GroupRecord[]>([]);
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    control,
    watch,
    setError,
    setValue,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<FarmerFormValues>({
    resolver: zodResolver(farmerSchema()) as Resolver<FarmerFormValues>,
    defaultValues: {
      group_id: "",
      ta_id: "",
      gvh_id: "",
      village_id: "",
      section_id: "",
      full_name: "",
      national_id: "",
      phone: "",
      gender: "M",
      age: undefined as unknown as number,
      household_size: undefined as unknown as number,
      farm_size_ha: null,
      disability_status: "NONE",
      biometric_ref: "",
      office_role: "",
      language: "",
      validation_status: "PENDING",
      ...defaultValues,
    },
  });

  useEffect(() => {
    listGroups()
      .then(setGroups)
      .catch(() => setGroups([]));
  }, []);

  const selectedGroupId = watch("group_id");
  const selectedGroup = useMemo(
    () => groups.find((g) => g.id === selectedGroupId) ?? null,
    [groups, selectedGroupId],
  );

  // Clear the location chain whenever the user picks a different group.
  // Skip the first render so we don't wipe pre-filled values on edit.
  const lastGroupIdRef = useRef<string | null>(null);
  useEffect(() => {
    if (lastGroupIdRef.current === null) {
      // Initial mount — remember the group_id but don't clear anything.
      lastGroupIdRef.current = selectedGroupId ?? "";
      return;
    }
    if (lastGroupIdRef.current === selectedGroupId) return;
    lastGroupIdRef.current = selectedGroupId ?? "";
    setValue("ta_id", "", { shouldDirty: true });
    setValue("gvh_id", "", { shouldDirty: true });
    setValue("village_id", "", { shouldDirty: true });
    setValue("section_id", "", { shouldDirty: true });
  }, [selectedGroupId, setValue]);

  const submit = async (values: FarmerFormValues) => {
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
            setError(field as keyof FarmerFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Unable to save the farmer.");
      } else {
        setFormError("An unexpected error occurred. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        sidebar={<FarmerFormSidebar group={selectedGroup} />}
        submitLabel={submitLabel}
        onCancel={() => navigate("/farmers")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        {/* ── Identity ───────────────────────────────────────── */}
        <FormSection
          icon={BadgeIcon}
          title="Identity"
          description="National ID and phone number are the two unique identifiers used to locate this farmer."
        >
          <FieldGrid cols={2}>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField label="Full name" required error={errors.full_name?.message}>
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="e.g. John Phiri"
                  {...register("full_name")}
                  error={Boolean(errors.full_name)}
                />
              </FormField>
            </Box>
            <FormField label="National ID" required error={errors.national_id?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. ZX12CV34"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("national_id")}
                error={Boolean(errors.national_id)}
              />
            </FormField>
            <FormField label="Phone" required error={errors.phone?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. 0888123456"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("phone")}
                error={Boolean(errors.phone)}
              />
            </FormField>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <Controller
                name="gender"
                control={control}
                render={({ field }) => (
                  <SegmentedField
                    label="Gender"
                    required
                    value={field.value}
                    onChange={field.onChange}
                    error={errors.gender?.message}
                    options={[
                      { value: "M", label: "Male", icon: MaleIcon },
                      { value: "F", label: "Female", icon: FemaleIcon },
                    ]}
                  />
                )}
              />
            </Box>
            <Box sx={{ gridColumn: { md: "1 / -1" } }}>
              <FormField
                label="Biometric reference"
                hint="Optional."
                error={errors.biometric_ref?.message}
              >
                <TextField
                  hiddenLabel
                  fullWidth
                  placeholder="Identifier from biometric device (optional)"
                  InputProps={{ sx: { fontFamily: "monospace" } }}
                  {...register("biometric_ref")}
                  error={Boolean(errors.biometric_ref)}
                />
              </FormField>
            </Box>
          </FieldGrid>
        </FormSection>

        {/* ── Group ─────────────────────────────────────────── */}
        <FormSection
          icon={GroupsIcon}
          title="Group"
          description="Every farmer must belong to a registered club or cooperative."
        >
          <Controller
            name="group_id"
            control={control}
            render={({ field }) => (
              <FormField label="Farmer group" required error={errors.group_id?.message}>
                <Autocomplete
                  options={groups}
                  value={groups.find((g) => g.id === field.value) ?? null}
                  onChange={(_e, value) => field.onChange(value?.id ?? "")}
                  getOptionLabel={(g) => g.name}
                  isOptionEqualToValue={(a, b) => a.id === b.id}
                  size="small"
                  renderOption={(props, option) => {
                    const { key, ...rest } = props as React.HTMLAttributes<HTMLLIElement> & {
                      key: string;
                    };
                    return (
                      <Box key={key} component="li" {...rest} sx={{ display: "block !important", py: 1 }}>
                        <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{option.name}</Typography>
                        <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                          <Box component="span" sx={{ fontFamily: "monospace" }}>
                            {option.group_code}
                          </Box>{" "}
                          · {option.district?.name ?? "—"}
                          {option.epa ? `, ${option.epa.name}` : ""}
                        </Typography>
                      </Box>
                    );
                  }}
                  renderInput={(params) => (
                    <TextField
                      {...params}
                      hiddenLabel
                      placeholder="Search by group name or code…"
                      error={Boolean(errors.group_id)}
                    />
                  )}
                />
              </FormField>
            )}
          />
        </FormSection>

        {/* ── Location ──────────────────────────────────────── */}
        <FormSection
          icon={LocationOnIcon}
          title="Location"
          description="Place of residence. District is inherited from the group; select the TA, GVH and village, and an extension section. Section is optional, as many villages are not linked to a section."
        >
          <LocationCascade
            lockDistrict
            value={{
              district_id: selectedGroup?.district?.id ?? null,
              ta_id: watch("ta_id") || null,
              gvh_id: watch("gvh_id") || null,
              village_id: watch("village_id") || null,
              section_id: watch("section_id") || null,
            }}
            onChange={(next) => {
              setValue("ta_id", next.ta_id ?? "", { shouldDirty: true });
              setValue("gvh_id", next.gvh_id ?? "", { shouldDirty: true });
              setValue("village_id", next.village_id ?? "", { shouldDirty: true });
              setValue("section_id", next.section_id ?? "", { shouldDirty: true });
            }}
            errors={{
              ta_id: errors.ta_id?.message,
              gvh_id: errors.gvh_id?.message,
              village_id: errors.village_id?.message,
              section_id: errors.section_id?.message,
            }}
          />
        </FormSection>

        {/* ── Demographics ──────────────────────────────────── */}
        <FormSection
          icon={AssessmentIcon}
          title="Demographics"
          description="Used in M&E reports — disaggregation by age, gender, household size, farm size, and disability type."
        >
          <FieldGrid cols={2}>
            <FormField label="Age" required error={errors.age?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 0, max: 120 }}
                placeholder="34"
                {...register("age", { valueAsNumber: true })}
                error={Boolean(errors.age)}
              />
            </FormField>
            <FormField label="Household size" required error={errors.household_size?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 1, max: 50 }}
                placeholder="5"
                {...register("household_size", { valueAsNumber: true })}
                error={Boolean(errors.household_size)}
              />
            </FormField>
            <FormField
              label="Farm size (hectares)"
              hint="Total cultivated land (optional)."
              error={errors.farm_size_ha?.message}
            >
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 0, max: 10000, step: 0.1 }}
                placeholder="e.g. 1.5"
                {...register("farm_size_ha", {
                  setValueAs: (v) =>
                    v === "" || v === null || v === undefined ? null : Number(v),
                })}
                error={Boolean(errors.farm_size_ha)}
              />
            </FormField>
            <FormField
              label="SMS language"
              hint={
                selectedGroup?.language
                  ? `Leave as "Same as group" to send messages in ${SMS_LANGUAGE_LABELS[selectedGroup.language]}, the group's language.`
                  : "Leave as \"Same as group\" unless the farmer requires messages in a different language."
              }
              error={errors.language?.message}
            >
              <TextField
                select
                hiddenLabel
                fullWidth
                defaultValue={defaultValues.language ?? ""}
                {...register("language")}
                error={Boolean(errors.language)}
                SelectProps={{ displayEmpty: true }}
              >
                <MenuItem value="">
                  Same as group{selectedGroup?.language ? ` (${SMS_LANGUAGE_LABELS[selectedGroup.language]})` : ""}
                </MenuItem>
                {SMS_LANGUAGES.map((code) => (
                  <MenuItem key={code} value={code}>
                    {SMS_LANGUAGE_LABELS[code]}
                  </MenuItem>
                ))}
              </TextField>
            </FormField>
            <FormField label="Disability" error={errors.disability_status?.message}>
              <TextField
                select
                hiddenLabel
                fullWidth
                defaultValue={defaultValues.disability_status ?? "NONE"}
                {...register("disability_status")}
                error={Boolean(errors.disability_status)}
              >
                <MenuItem value="NONE">None</MenuItem>
                <MenuItem value="PHYSICAL">Physical</MenuItem>
                <MenuItem value="VISUAL">Visual</MenuItem>
                <MenuItem value="HEARING">Hearing</MenuItem>
              </TextField>
            </FormField>
            <FormField
              label="Role"
              hint="Optional. Assign the member as the group's chairperson, secretary or treasurer."
              error={errors.office_role?.message}
            >
              <TextField
                select
                hiddenLabel
                fullWidth
                defaultValue={defaultValues.office_role ?? ""}
                {...register("office_role")}
                error={Boolean(errors.office_role)}
                // "Member" is the empty value, and MUI paints a zero-width
                // space rather than an option's label whenever the value is
                // "" — so the box looked blank for every ordinary member while
                // the three offices displayed fine. displayEmpty is what makes
                // Select render the empty option's label.
                SelectProps={{ displayEmpty: true }}
              >
                <MenuItem value="">Member</MenuItem>
                <MenuItem value="CHAIRPERSON">Chairperson</MenuItem>
                <MenuItem value="SECRETARY">Secretary</MenuItem>
                <MenuItem value="TREASURER">Treasurer</MenuItem>
              </TextField>
            </FormField>
          </FieldGrid>
        </FormSection>

        {/* ── Validation ────────────────────────────────────── */}
        <FormSection
          icon={VerifiedIcon}
          title="Validation"
          description={
            mode === "create"
              ? "New registrations remain pending until reviewed by a community validator."
              : "Status transitions are recorded in the audit trail."
          }
        >
          <Controller
            name="validation_status"
            control={control}
            render={({ field }) => (
              <SegmentedField
                label="Status"
                hideLabel
                value={field.value}
                onChange={field.onChange}
                variant="card"
                error={errors.validation_status?.message}
                options={[
                  {
                    value: "PENDING",
                    label: "Pending",
                    description: "Awaiting community validation.",
                    tone: "warning",
                  },
                  {
                    value: "VALIDATED",
                    label: "Validated",
                    description: "Eligible to receive vouchers.",
                    tone: "success",
                  },
                  {
                    value: "REJECTED",
                    label: "Rejected",
                    description: "Failed community validation (duplicate, ineligible).",
                    tone: "error",
                  },
                  {
                    value: "DEREGISTERED",
                    label: "Deregistered",
                    description: "Removed from the programme.",
                    tone: "neutral",
                  },
                ]}
              />
            )}
          />
        </FormSection>
      </FormShell>
    </Box>
  );
}

function FarmerFormSidebar({ group }: { group: GroupRecord | null }) {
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
            Group preview
          </Typography>
        </Box>
        <Box sx={{ p: 2.5 }}>
          {!group ? (
            <Stack alignItems="flex-start" gap={0.75}>
              <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
                Select a group above to view its details and remaining capacity.
              </Typography>
            </Stack>
          ) : (
            <Stack gap={1.25}>
              <Box sx={{ lineHeight: 1.3 }}>
                <Typography sx={{ fontSize: 14, fontWeight: 700 }}>{group.name}</Typography>
                <Typography
                  sx={{ fontSize: 11.5, fontFamily: "monospace", color: "text.secondary" }}
                >
                  {group.group_code}
                </Typography>
              </Box>
              <Stack direction="row" alignItems="center" gap={0.75}>
                <LocationOnIcon sx={{ fontSize: 14, color: "text.disabled" }} />
                <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                  {group.district?.name ?? "—"}
                  {group.epa ? ` · ${group.epa.name}` : ""}
                </Typography>
              </Stack>
              <Box
                sx={{
                  mt: 0.5,
                  px: 1.5,
                  py: 1,
                  borderRadius: 1.5,
                  bgcolor: "rgba(0,110,182,0.06)",
                  border: 1,
                  borderColor: "rgba(0,110,182,0.10)",
                }}
              >
                <Typography sx={{ fontSize: 11, color: "text.secondary", letterSpacing: 0.4 }}>
                  Capacity
                </Typography>
                <Typography
                  sx={{
                    fontSize: 16,
                    fontWeight: 800,
                    fontFamily: '"Albert Sans", sans-serif',
                    color: "primary.dark",
                    fontVariantNumeric: "tabular-nums",
                  }}
                >
                  {group.farmers_count ?? 0}{" "}
                  {group.max_members !== null && (
                    <Box component="span" sx={{ fontWeight: 500, color: "text.disabled", fontSize: 14 }}>
                      / {group.max_members}
                    </Box>
                  )}
                </Typography>
              </Box>
            </Stack>
          )}
        </Box>
      </Box>

      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          p: 2.5,
        }}
      >
        <Stack direction="row" alignItems="flex-start" gap={1.25}>
          <Box
            sx={{
              width: 28,
              height: 28,
              borderRadius: 1.25,
              display: "grid",
              placeItems: "center",
              bgcolor: "rgba(249,168,37,0.14)",
              color: "#8d6e00",
              flexShrink: 0,
            }}
          >
            <LightbulbOutlinedIcon sx={{ fontSize: 16 }} />
          </Box>
          <Box sx={{ lineHeight: 1.4 }}>
            <Typography sx={{ fontSize: 12.5, fontWeight: 700, color: "text.primary" }}>
              Purpose of this data
            </Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.5 }}>
              Demographic data supports outreach reporting to the programme&apos;s donor and SAPP II monitoring. Validation
              status determines eligibility for voucher allocation.
            </Typography>
          </Box>
        </Stack>
      </Box>
    </>
  );
}
