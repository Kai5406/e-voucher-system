import { useEffect, useRef, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import {
  Alert,
  Box,
  Button,
  Chip,
  Drawer,
  IconButton,
  MenuItem,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import CloseIcon from "@mui/icons-material/esm/Close";
import PersonAddAlt1Icon from "@mui/icons-material/esm/PersonAddAlt1";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import MaleIcon from "@mui/icons-material/esm/Male";
import FemaleIcon from "@mui/icons-material/esm/Female";
import StarIcon from "@mui/icons-material/esm/Star";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, SegmentedField } from "../../../components/form";
import LocationCascade from "../../locations/components/LocationCascade";
import { TOPBAR_HEIGHT } from "../../../layouts/constants";
import { useToast } from "../../../lib/toast";
import { createFarmer } from "../api";
import { farmerSchema, type FarmerFormValues } from "../schema";
import type { FarmerRecord } from "../types";

interface FarmerCreateDrawerProps {
  open: boolean;
  onClose: () => void;
  group: {
    id: string;
    name: string;
    group_code: string;
    /** District is inherited by the farmer from the group at registration time. */
    district?: { id: string; name: string; code: string } | null;
    /** EPA the group operates under — surfaces in the drawer header for context. */
    epa?: string | null;
    farmers_count: number;
    max_members: number | null;
  };
  /**
   * Roles currently held by other members of the group. The Office-role
   * select disables these so the officer can't try to assign a second
   * chairperson; the backend enforces the same rule.
   */
  takenRoles?: Array<"CHAIRPERSON" | "SECRETARY" | "TREASURER">;
  /** Fired after each successful create so the parent (Group view) can refresh. */
  onCreated?: (farmer: FarmerRecord) => void;
}

/**
 * Right-side drawer that keeps the **group context** locked at the top while
 * the user registers farmers one after the other without a page navigation.
 * Designed for officers entering ~25 members at a sitting — submit drops the
 * just-created member into the group's accordion behind the drawer, then the
 * form resets to a fresh state with focus on the first field so the next
 * member can be typed immediately.
 *
 * The group is pre-bound; group_id is not editable inside the drawer.
 */
export default function FarmerCreateDrawer({
  open,
  onClose,
  group,
  takenRoles = [],
  onCreated,
}: FarmerCreateDrawerProps) {
  const toast = useToast();
  const [formError, setFormError] = useState<string | null>(null);
  const [recentlyAdded, setRecentlyAdded] = useState<string[]>([]);
  const firstFieldRef = useRef<HTMLInputElement | null>(null);

  // No limit set: the group is open and never full.
  const limit = group.max_members;
  const isFull = limit !== null && group.farmers_count >= limit;
  const remaining = limit === null ? null : Math.max(0, limit - group.farmers_count);

  const {
    register,
    handleSubmit,
    control,
    reset,
    setError,
    setFocus,
    setValue,
    watch,
    formState: { errors, isSubmitting },
  } = useForm<FarmerFormValues>({
    resolver: zodResolver(farmerSchema()) as Resolver<FarmerFormValues>,
    defaultValues: blankValues(group.id),
  });

  // Reset to a clean slate every time the drawer opens.
  useEffect(() => {
    if (open) {
      reset(blankValues(group.id));
      setFormError(null);
      setRecentlyAdded([]);
      // Small defer so the drawer transition completes before focus jumps.
      setTimeout(() => setFocus("full_name"), 250);
    }
  }, [open, group.id, reset, setFocus]);

  const submit = async (values: FarmerFormValues) => {
    setFormError(null);
    try {
      const created = await createFarmer({
        ...values,
        biometric_ref: values.biometric_ref || null,
        office_role: values.office_role || null,
        language: values.language || null,
        ta_id: values.ta_id || null,
        gvh_id: values.gvh_id || null,
        village_id: values.village_id || null,
        section_id: values.section_id || null,
      });
      onCreated?.(created);
      setRecentlyAdded((prev) => [created.full_name, ...prev].slice(0, 5));
      toast.success("Farmer registered.", { description: created.full_name });
      // Fresh form, focus the first field — keep the officer in flow.
      reset(blankValues(group.id));
      setTimeout(() => setFocus("full_name"), 50);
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
        setFormError(data?.message ?? "Unable to register the farmer.");
      } else {
        setFormError("An unexpected error occurred. Please try again.");
      }
    }
  };

  return (
    <Drawer
      anchor="right"
      open={open}
      onClose={onClose}
      // Keep the fixed top bar visible above the drawer so the group's
      // name in the gradient header isn't clipped — slide the drawer
      // in below the bar instead of over it.
      sx={{ "& .MuiBackdrop-root": { top: TOPBAR_HEIGHT } }}
      PaperProps={{
        sx: {
          top: `${TOPBAR_HEIGHT}px`,
          height: `calc(100% - ${TOPBAR_HEIGHT}px)`,
          width: { xs: "100%", sm: 520, md: 580 },
          maxWidth: "100vw",
          display: "flex",
          flexDirection: "column",
        },
      }}
    >
      {/* ── Locked group context (sticky header) ───────────────── */}
      <Box
        sx={{
          flexShrink: 0,
          background: "linear-gradient(135deg, #006eb6 0%, #004f88 100%)",
          color: "#fff",
          px: 3,
          py: 2.5,
        }}
      >
        <Stack direction="row" alignItems="flex-start" justifyContent="space-between" gap={2}>
          <Box sx={{ minWidth: 0 }}>
            <Stack direction="row" alignItems="center" gap={1}>
              <PersonAddAlt1Icon sx={{ fontSize: 18, opacity: 0.95 }} />
              <Typography
                sx={{
                  fontSize: 10.5,
                  letterSpacing: 1.2,
                  textTransform: "uppercase",
                  fontWeight: 700,
                  opacity: 0.9,
                }}
              >
                Register farmer
              </Typography>
            </Stack>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontSize: 20,
                fontWeight: 700,
                mt: 0.5,
                lineHeight: 1.2,
              }}
            >
              {group.name}
            </Typography>
            <Stack direction="row" gap={1.5} alignItems="center" sx={{ mt: 0.5, flexWrap: "wrap" }}>
              <Typography sx={{ fontSize: 12, fontFamily: "monospace", opacity: 0.85 }}>
                {group.group_code}
              </Typography>
              {group.district && (
                <Typography sx={{ fontSize: 12, opacity: 0.85 }}>
                  · {group.district.name}
                  {group.epa ? `, ${group.epa}` : ""}
                </Typography>
              )}
            </Stack>
          </Box>
          <IconButton
            onClick={onClose}
            size="small"
            sx={{
              color: "#fff",
              bgcolor: "rgba(255,255,255,0.12)",
              "&:hover": { bgcolor: "rgba(255,255,255,0.22)" },
              flexShrink: 0,
            }}
            aria-label="Close drawer"
          >
            <CloseIcon sx={{ fontSize: 18 }} />
          </IconButton>
        </Stack>

        <Stack direction="row" gap={1} sx={{ mt: 1.5, flexWrap: "wrap" }}>
          <Chip
            size="small"
            label={
              limit === null ? `${group.farmers_count} members` : `${group.farmers_count} / ${limit} members`
            }
            sx={{
              height: 22,
              fontSize: 11,
              fontWeight: 700,
              bgcolor: "rgba(255,255,255,0.18)",
              color: "#fff",
            }}
          />
          {remaining !== null && !isFull && (
            <Chip
              size="small"
              label={`${remaining} slot${remaining === 1 ? "" : "s"} left`}
              sx={{
                height: 22,
                fontSize: 11,
                fontWeight: 700,
                bgcolor: "rgba(249,168,37,0.20)",
                color: "#f9a825",
              }}
            />
          )}
        </Stack>
      </Box>

      {/* ── Recently-added strip (in-session, ephemeral) ─────── */}
      {recentlyAdded.length > 0 && (
        <Box
          sx={{
            px: 3,
            py: 1.25,
            borderBottom: 1,
            borderColor: "divider",
            bgcolor: "rgba(0,110,182,0.04)",
          }}
        >
          <Typography
            sx={{
              fontSize: 10.5,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
              mb: 0.75,
            }}
          >
            Added this session ({recentlyAdded.length})
          </Typography>
          <Stack direction="row" gap={0.5} flexWrap="wrap">
            {recentlyAdded.map((name, i) => (
              <Chip
                key={`${name}-${i}`}
                size="small"
                icon={<CheckCircleIcon sx={{ fontSize: 14 }} />}
                label={name}
                sx={{
                  height: 22,
                  fontSize: 11,
                  fontWeight: 600,
                  bgcolor: "rgba(0,110,182,0.10)",
                  color: "primary.dark",
                  "& .MuiChip-icon": { color: "primary.main" },
                }}
              />
            ))}
          </Stack>
        </Box>
      )}

      {/* ── Body (scrollable form) ───────────────────────────── */}
      <Box
        component="form"
        onSubmit={handleSubmit(submit)}
        sx={{
          flex: 1,
          // minHeight: 0 is the magic that lets a flex child actually
          // shrink below its content size and hand control to overflowY.
          // Without it, the form's natural height overruns the drawer
          // and the sticky footer covers the last section.
          minHeight: 0,
          overflowY: "auto",
          px: 3,
          py: 2.5,
          display: "flex",
          flexDirection: "column",
          gap: 2.5,
          // Always-visible, themed scrollbar so the user can see how
          // much form is left and grab the thumb on long forms.
          "&::-webkit-scrollbar": { width: 10 },
          "&::-webkit-scrollbar-track": { background: "transparent" },
          "&::-webkit-scrollbar-thumb": {
            background: "rgba(0,110,182,0.28)",
            borderRadius: 8,
            border: "2px solid transparent",
            backgroundClip: "padding-box",
          },
          "&::-webkit-scrollbar-thumb:hover": {
            background: "rgba(0,110,182,0.48)",
            backgroundClip: "padding-box",
          },
          scrollbarWidth: "thin",
          scrollbarColor: "rgba(0,110,182,0.28) transparent",
        }}
      >
        {isFull && (
          <Alert severity="warning" sx={{ borderRadius: 1.5 }}>
            This group has reached its capacity ({group.max_members} members). Increase the
            limit on the group edit page before adding more members.
          </Alert>
        )}
        {formError && (
          <Alert severity="error" sx={{ borderRadius: 1.5 }}>
            {formError}
          </Alert>
        )}

        <FormSection
          icon={GroupsIcon}
          title="Identity"
          description="Name, national ID and phone. Biometric reference is optional."
        >
          <FieldGrid cols={1}>
            <FormField label="Full name" required error={errors.full_name?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. John Phiri"
                inputRef={firstFieldRef}
                {...register("full_name")}
                error={Boolean(errors.full_name)}
                disabled={isFull}
              />
            </FormField>
          </FieldGrid>
          <FieldGrid cols={2}>
            <FormField label="National ID" required error={errors.national_id?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="ZX12CV34"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("national_id")}
                error={Boolean(errors.national_id)}
                disabled={isFull}
              />
            </FormField>
            <FormField label="Phone" required error={errors.phone?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="0888123456"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("phone")}
                error={Boolean(errors.phone)}
                disabled={isFull}
              />
            </FormField>
          </FieldGrid>
          <FieldGrid cols={1}>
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
          </FieldGrid>
          <FieldGrid cols={1}>
            <FormField
              label="Biometric reference"
              hint="Optional."
              error={errors.biometric_ref?.message}
            >
              <TextField
                hiddenLabel
                fullWidth
                placeholder="Identifier from biometric device"
                InputProps={{ sx: { fontFamily: "monospace" } }}
                {...register("biometric_ref")}
                error={Boolean(errors.biometric_ref)}
                disabled={isFull}
              />
            </FormField>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={GroupsIcon}
          title="Demographics"
          description="Age, household size, farm size and disability, used for M&E reporting."
        >
          <FieldGrid cols={3}>
            <FormField label="Age" required error={errors.age?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 0, max: 120 }}
                placeholder="34"
                {...register("age", { valueAsNumber: true })}
                error={Boolean(errors.age)}
                disabled={isFull}
              />
            </FormField>
            <FormField label="Household" required error={errors.household_size?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 1, max: 50 }}
                placeholder="5"
                {...register("household_size", { valueAsNumber: true })}
                error={Boolean(errors.household_size)}
                disabled={isFull}
              />
            </FormField>
            <FormField label="Farm (ha)" error={errors.farm_size_ha?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="number"
                inputProps={{ min: 0, max: 10000, step: 0.1 }}
                placeholder="1.5"
                {...register("farm_size_ha", {
                  setValueAs: (v) =>
                    v === "" || v === null || v === undefined ? null : Number(v),
                })}
                error={Boolean(errors.farm_size_ha)}
                disabled={isFull}
              />
            </FormField>
          </FieldGrid>
          <FieldGrid cols={1}>
            <FormField label="Disability" error={errors.disability_status?.message}>
              <TextField
                select
                hiddenLabel
                fullWidth
                defaultValue="NONE"
                {...register("disability_status")}
                error={Boolean(errors.disability_status)}
                disabled={isFull}
              >
                <MenuItem value="NONE">None</MenuItem>
                <MenuItem value="PHYSICAL">Physical</MenuItem>
                <MenuItem value="VISUAL">Visual</MenuItem>
                <MenuItem value="HEARING">Hearing</MenuItem>
              </TextField>
            </FormField>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={LocationOnIcon}
          title="Location"
          description="District is inherited from the group. Select the TA, GVH and village, and an extension section. Section is optional where the village is not linked to a section."
        >
          <LocationCascade
            lockDistrict
            value={{
              district_id: group.district?.id ?? null,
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

        <FormSection
          icon={StarIcon}
          title="Role (optional)"
          description="Assign this farmer as the group's chairperson, secretary or treasurer. Each role can be held by only one member."
        >
          <FieldGrid cols={1}>
            <FormField label="Role" error={errors.office_role?.message}>
              <Controller
                name="office_role"
                control={control}
                render={({ field }) => (
                  <TextField
                    select
                    hiddenLabel
                    fullWidth
                    value={field.value ?? ""}
                    onChange={field.onChange}
                    onBlur={field.onBlur}
                    inputRef={field.ref}
                    error={Boolean(errors.office_role)}
                    disabled={isFull}
                    // Without this, picking "Member" leaves the closed select
                    // blank: MUI only renders an option's label for an empty
                    // value when displayEmpty is set. The three offices have
                    // non-empty values, which is why only they showed.
                    SelectProps={{ displayEmpty: true }}
                  >
                    <MenuItem value="">Member</MenuItem>
                    <MenuItem value="CHAIRPERSON" disabled={takenRoles.includes("CHAIRPERSON")}>
                      Chairperson{takenRoles.includes("CHAIRPERSON") ? " · already assigned" : ""}
                    </MenuItem>
                    <MenuItem value="SECRETARY" disabled={takenRoles.includes("SECRETARY")}>
                      Secretary{takenRoles.includes("SECRETARY") ? " · already assigned" : ""}
                    </MenuItem>
                    <MenuItem value="TREASURER" disabled={takenRoles.includes("TREASURER")}>
                      Treasurer{takenRoles.includes("TREASURER") ? " · already assigned" : ""}
                    </MenuItem>
                  </TextField>
                )}
              />
            </FormField>
          </FieldGrid>
        </FormSection>
      </Box>

      {/* ── Sticky submit bar ────────────────────────────────── */}
      <Box
        sx={{
          flexShrink: 0,
          borderTop: 1,
          borderColor: "divider",
          px: 3,
          py: 2,
          display: "flex",
          gap: 1.5,
          alignItems: "center",
          bgcolor: "background.paper",
        }}
      >
        <Typography sx={{ fontSize: 12, color: "text.secondary", flex: 1 }}>
          {isFull
            ? "Capacity reached. Close this panel and increase the group limit to add more members."
            : recentlyAdded.length > 0
            ? "The form resets after each save, ready for the next member."
            : "The form resets after each save so members can be registered in sequence."}
        </Typography>
        <Button color="inherit" onClick={onClose} sx={{ flexShrink: 0 }}>
          Done
        </Button>
        <Button
          type="submit"
          variant="contained"
          color="primary"
          disabled={isFull || isSubmitting}
          onClick={handleSubmit(submit)}
          sx={{ flexShrink: 0, minWidth: 160, fontWeight: 700 }}
        >
          {isSubmitting ? "Registering…" : "Register & next"}
        </Button>
      </Box>
    </Drawer>
  );
}

function blankValues(groupId: string): FarmerFormValues {
  return {
    group_id: groupId,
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
  };
}
