import { useEffect, useMemo, useState, type ReactNode } from "react";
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
import GroupsIcon from "@mui/icons-material/esm/Groups";
import Inventory2Icon from "@mui/icons-material/esm/Inventory2";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import FormField from "../../../components/resource/FormField";
import { FormSection, FormShell } from "../../../components/form";
import { groupVoucherSchema, type GroupVoucherFormValues } from "../schema";
import { pageGroups } from "../../groups/api";
import type { GroupRecord } from "../../groups/types";
import { listPackages } from "../../packages/api";
import type { PackageRecord } from "../../packages/types";
import { PACKAGE_TYPE_LABELS, PACKAGE_TYPE_TONES, type PackageTypeTone } from "../../packages/types";

interface GroupVoucherFormProps {
  /** Rendered above this form's own sections — the allocation-mode switch. */
  leading?: ReactNode;
  submitLabel: string;
  onSubmit: (values: GroupVoucherFormValues) => Promise<void>;
}

/** Rows per search request. The server clamps `per_page` at 100. */
const PICKER_PAGE_SIZE = 50;

const TYPE_LABEL: Record<string, string> = PACKAGE_TYPE_LABELS;
const TYPE_COLOR: Record<string, PackageTypeTone> = PACKAGE_TYPE_TONES;

export default function GroupVoucherForm({ leading, submitLabel, onSubmit }: GroupVoucherFormProps) {
  const navigate = useNavigate();
  const [groupOptions, setGroupOptions] = useState<GroupRecord[]>([]);
  const [groupSearch, setGroupSearch] = useState("");
  const [groupsLoading, setGroupsLoading] = useState(false);
  // Kept out of the search results so the chosen group survives the next
  // keystroke — an Autocomplete whose value is missing from its options
  // silently renders blank.
  const [pinnedGroup, setPinnedGroup] = useState<GroupRecord | null>(null);
  const [packages, setPackages] = useState<PackageRecord[]>([]);
  const [formError, setFormError] = useState<string | null>(null);

  const {
    handleSubmit,
    control,
    watch,
    setError,
    formState: { isSubmitting, isDirty },
  } = useForm<GroupVoucherFormValues>({
    resolver: zodResolver(groupVoucherSchema()) as Resolver<GroupVoucherFormValues>,
    defaultValues: { group_id: "", package_id: "" },
  });

  useEffect(() => {
    void listPackages()
      .then(setPackages)
      .catch(() => setPackages([]));
  }, []);

  // Searched on the server, by group code above all — that is the identifier
  // printed on the group's paperwork and the one an officer has to hand. A
  // national programme has far too many groups to put in a dropdown; an empty
  // query returns the first page so the picker is usable before anyone types.
  useEffect(() => {
    const query = groupSearch.trim();
    setGroupsLoading(true);

    const handle = window.setTimeout(() => {
      void pageGroups({ search: query || undefined, per_page: PICKER_PAGE_SIZE })
        .then((res) => setGroupOptions(res.data))
        .catch(() => setGroupOptions([]))
        .finally(() => setGroupsLoading(false));
    }, 250);

    return () => window.clearTimeout(handle);
  }, [groupSearch]);

  // Groups that cannot receive a run stay in the list, disabled, with the
  // reason attached. Filtering them out instead would leave an officer hunting
  // for a group that looks like it has been deleted — the reason is the useful
  // part, because validating the group is a thing they can go and do.
  // Member-level readiness is NOT considered here; that is reported per farmer
  // by the run itself.
  const groupBlocker = (group: GroupRecord): string | null => {
    if (group.validation_status !== "VALIDATED") return "Not validated yet";
    if (group.status !== "ACTIVE") return "Suspended";
    return null;
  };
  const selectableGroups = useMemo(() => {
    if (pinnedGroup === null || groupOptions.some((g) => g.id === pinnedGroup.id)) {
      return groupOptions;
    }
    return [pinnedGroup, ...groupOptions];
  }, [groupOptions, pinnedGroup]);
  const activePackages = useMemo(() => packages.filter((p) => p.is_active), [packages]);

  const groupId = watch("group_id");
  const packageId = watch("package_id");
  const selectedGroup = useMemo(
    () => selectableGroups.find((g) => g.id === groupId) ?? null,
    [selectableGroups, groupId],
  );
  const selectedPackage = useMemo(
    () => activePackages.find((p) => p.id === packageId) ?? null,
    [activePackages, packageId],
  );

  const submit = async (values: GroupVoucherFormValues) => {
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
            setError(field as keyof GroupVoucherFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Unable to run the group allocation.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        sidebar={<GroupAllocationPreview group={selectedGroup} pkg={selectedPackage} />}
        submitLabel={submitLabel}
        onCancel={() => navigate("/vouchers")}
        submitting={isSubmitting}
        submitDisabled={!isDirty}
        bannerHint={groupId && packageId ? "Ready to run" : "Select a group and a package"}
      >
        {leading}

        <FormSection
          icon={GroupsIcon}
          title="Group"
          description="Search by group code or name. The group must be validated first; every member is then considered, and anyone not yet validated or already holding this entitlement is skipped and listed by name afterwards."
        >
          <Controller
            control={control}
            name="group_id"
            render={({ field, fieldState }) => (
              <FormField label="Group" hideLabel required error={fieldState.error?.message}>
                <Autocomplete<GroupRecord, false, false, false>
                  options={selectableGroups}
                  value={selectableGroups.find((g) => g.id === field.value) ?? null}
                  onChange={(_, value) => {
                    setPinnedGroup(value);
                    field.onChange(value?.id ?? "");
                  }}
                  onInputChange={(_, value, reason) => {
                    // "reset" fires when a selection writes its label back into
                    // the box; treating that as a query would re-search for the
                    // group just chosen.
                    if (reason === "input") setGroupSearch(value);
                  }}
                  getOptionLabel={(option) => option.name}
                  getOptionDisabled={(option) => groupBlocker(option) !== null}
                  isOptionEqualToValue={(opt, val) => opt.id === val.id}
                  size="small"
                  // The server did the matching.
                  filterOptions={(options) => options}
                  loading={groupsLoading}
                  loadingText="Searching…"
                  noOptionsText={
                    groupSearch.trim() ? "No group matches that search" : "No groups registered"
                  }
                  renderOption={(props, option) => {
                    const { key, ...rest } = props as React.HTMLAttributes<HTMLLIElement> & {
                      key: string;
                    };
                    const members = option.farmers_count ?? 0;
                    const blocker = groupBlocker(option);
                    return (
                      <Box key={key} component="li" {...rest} sx={{ display: "block !important", py: 1 }}>
                        <Stack direction="row" justifyContent="space-between" alignItems="center" gap={1}>
                          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                            {option.name}
                          </Typography>
                          {blocker ? (
                            <Chip
                              size="small"
                              label={blocker}
                              color="warning"
                              variant="outlined"
                              sx={{ fontSize: 10.5, height: 19 }}
                            />
                          ) : (
                            <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                              {members} member{members === 1 ? "" : "s"}
                            </Typography>
                          )}
                        </Stack>
                        <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                          <Box component="span" sx={{ fontFamily: "monospace" }}>
                            {option.group_code}
                          </Box>
                          {option.district?.name && <> · {option.district.name}</>}
                        </Typography>
                      </Box>
                    );
                  }}
                  renderInput={(params) => (
                    <TextField
                      {...params}
                      hiddenLabel
                      placeholder="Search by group code or name…"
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
          description="Only active packages are listed. All members issued a voucher receive the same package."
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
                      placeholder="Select a package…"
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

function GroupAllocationPreview({
  group,
  pkg,
}: {
  group: GroupRecord | null;
  pkg: PackageRecord | null;
}) {
  const members = group?.farmers_count ?? 0;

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
            Run preview
          </Typography>
        </Stack>
      </Box>
      <Box sx={{ p: 2.5 }}>
        {!group ? (
          <Typography sx={{ fontSize: 12.5, color: "text.disabled" }}>
            Select a group above to see how many members this run will consider.
          </Typography>
        ) : (
          <Stack gap={1.25}>
            <Box sx={{ lineHeight: 1.3 }}>
              <Typography sx={{ fontSize: 13.5, fontWeight: 700 }}>{group.name}</Typography>
              <Typography
                sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}
              >
                {group.group_code}
              </Typography>
            </Box>
            {group.district?.name && (
              <Stack direction="row" alignItems="center" gap={0.5}>
                <LocationOnIcon sx={{ fontSize: 14, color: "text.disabled" }} />
                <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                  {group.district.name}
                  {group.epa?.name ? ` · ${group.epa.name}` : ""}
                </Typography>
              </Stack>
            )}
            <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
              {members} member{members === 1 ? "" : "s"} on the roster
            </Typography>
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

        {group && pkg && (
          <Box
            sx={{
              mt: 2,
              px: 1.5,
              py: 1,
              borderRadius: 1.5,
              bgcolor: "rgba(0,110,182,0.06)",
              border: 1,
              borderColor: "rgba(0,110,182,0.15)",
            }}
          >
            <Typography sx={{ fontSize: 12, color: "primary.dark", lineHeight: 1.5 }}>
              This run may be repeated safely. A member who already holds this entitlement is
              skipped and is never issued a second voucher.
            </Typography>
          </Box>
        )}
      </Box>
    </Box>
  );
}
