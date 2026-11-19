import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import {
  Accordion,
  AccordionDetails,
  AccordionSummary,
  Box,
  Button,
  Chip,
  CircularProgress,
  Divider,
  IconButton,
  InputAdornment,
  Menu,
  MenuItem,
  Stack,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import VerifiedIcon from "@mui/icons-material/esm/Verified";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import PersonAddAlt1Icon from "@mui/icons-material/esm/PersonAddAlt1";
import ExpandMoreIcon from "@mui/icons-material/esm/ExpandMore";
import SearchIcon from "@mui/icons-material/esm/Search";
import LaunchIcon from "@mui/icons-material/esm/Launch";
import MoreVertIcon from "@mui/icons-material/esm/MoreVert";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import GavelIcon from "@mui/icons-material/esm/Gavel";
import PhoneIcon from "@mui/icons-material/esm/Phone";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import StarIcon from "@mui/icons-material/esm/Star";
import TranslateIcon from "@mui/icons-material/esm/Translate";
import { SMS_LANGUAGE_LABELS } from "../../notifications/types";
import PageHeader from "../../../components/resource/PageHeader";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import EmptyState from "../../../components/resource/EmptyState";
import FarmerCreateDrawer from "../../farmers/components/FarmerCreateDrawer";
import { changeFarmerValidation } from "../../farmers/api";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { getGroup, validateGroup } from "../api";
import { OFFICE_ROLE_LABEL, OFFICE_ROLE_ORDER } from "../types";
import { GROUP_TYPE_LABELS } from "../types";
import type {
  GroupOfficeBearer,
  GroupOfficeRole,
  GroupRecord,
  GroupRosterMember,
} from "../types";

type ValidationStatus = GroupRosterMember["validation_status"];
type AllocationStatus = GroupRosterMember["allocation_status"];

const VALIDATION_LABEL: Record<ValidationStatus, string> = {
  PENDING: "Pending",
  VALIDATED: "Validated",
  REJECTED: "Rejected",
  DEREGISTERED: "Deregistered",
};

const VALIDATION_COLOR: Record<ValidationStatus, "default" | "success" | "info" | "error"> = {
  // PMU, November 2026: pending blue, validated green, rejected red.
  PENDING: "info",
  VALIDATED: "success",
  REJECTED: "error",
  DEREGISTERED: "default",
};

const ALLOCATION_COLOR: Record<AllocationStatus, "primary" | "warning" | "default"> = {
  FULL: "primary",
  PARTIAL: "warning",
  NONE: "default",
};

const ALLOCATION_LABEL: Record<AllocationStatus, string> = {
  FULL: "Full allocation",
  PARTIAL: "Partial",
  NONE: "No vouchers",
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

export default function GroupViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("groups.update");
  const canValidateGroup = can("groups.validate");
  const canValidateFarmer = can("farmers.validate");
  const canCreateFarmer = can("farmers.create");

  const [group, setGroup] = useState<GroupRecord | null>(null);
  const [memberFilter, setMemberFilter] = useState("");
  const [expanded, setExpanded] = useState<string | null>(null);
  const [validateOpen, setValidateOpen] = useState(false);
  const [validating, setValidating] = useState(false);
  const [addOpen, setAddOpen] = useState(false);

  const load = useCallback(async () => {
    setGroup(await getGroup(id));
  }, [id]);

  useEffect(() => {
    void load();
  }, [load]);

  const confirmValidate = async () => {
    if (!group) return;
    setValidating(true);
    try {
      const updated = await validateGroup(group.id);
      setGroup({ ...group, ...updated });
      toast.success("Group validated.", { description: group.name });
      setValidateOpen(false);
    } catch {
      toast.error("Could not validate the group.");
    } finally {
      setValidating(false);
    }
  };

  const stats = useMemo(() => {
    const members = group?.farmers ?? [];
    return {
      total: group?.farmers_count ?? members.length,
      validated: members.filter((m) => m.validation_status === "VALIDATED").length,
      pending: members.filter((m) => m.validation_status === "PENDING").length,
      fullyAllocated: members.filter((m) => m.allocation_status === "FULL").length,
      redeemed: group?.redeemed_vouchers_count ?? 0,
    };
  }, [group]);

  const takenOfficeRoles = useMemo(
    () =>
      (group?.farmers ?? [])
        .map((m) => m.office_role)
        .filter((r): r is GroupOfficeRole => r != null),
    [group],
  );

  const filteredMembers = useMemo(() => {
    const q = memberFilter.trim().toLowerCase();
    const all = group?.farmers ?? [];
    if (!q) return all;
    return all.filter(
      (m) =>
        m.full_name.toLowerCase().includes(q) ||
        m.farmer_code.toLowerCase().includes(q) ||
        m.national_id.toLowerCase().includes(q) ||
        m.phone.toLowerCase().includes(q),
    );
  }, [group, memberFilter]);

  if (!group) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  // No limit set: the group is open (PMU, November 2026).
  const limit = group.max_members;
  const capacityHint =
    limit === null
      ? "Open group, no member limit"
      : `${Math.min(100, Math.round((stats.total / limit) * 100))}% of capacity (${limit})`;

  return (
    <>
      <PageHeader
        title={group.name}
        crumbs={[{ label: "Groups", to: "/groups" }, { label: group.name }]}
        actions={
          <Stack direction="row" spacing={1}>
            {group.validation_status === "PENDING" && canValidateGroup && (
              <Button
                variant="outlined"
                size="small"
                color="primary"
                startIcon={<CheckCircleIcon sx={{ fontSize: 16 }} />}
                onClick={() => setValidateOpen(true)}
              >
                Validate group
              </Button>
            )}
            {canWrite && (
              <Button
                variant="outlined"
                size="small"
                color="inherit"
                startIcon={<EditIcon sx={{ fontSize: 16 }} />}
                onClick={() => navigate(`/groups/${id}/edit`)}
              >
                Edit
              </Button>
            )}
            {canCreateFarmer && (
              <Button
                variant="contained"
                size="small"
                color="primary"
                startIcon={<PersonAddAlt1Icon sx={{ fontSize: 16 }} />}
                onClick={() => setAddOpen(true)}
                disabled={limit !== null && stats.total >= limit}
              >
                Add member
              </Button>
            )}
          </Stack>
        }
      />

      {/* ── Stat strip ─────────────────────────────────────────── */}
      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: { xs: "repeat(2, 1fr)", md: "repeat(5, 1fr)" },
          gap: 1.5,
          mb: 2,
        }}
      >
        <StatCard
          accent="primary"
          label="Members"
          value={stats.total}
          hint={capacityHint}
        />
        <StatCard
          accent="success"
          label="Validated"
          value={stats.validated}
          hint={
            stats.total > 0
              ? `${Math.round((stats.validated / stats.total) * 100)}% of group`
              : undefined
          }
        />
        <StatCard
          accent="warning"
          label="Pending"
          value={stats.pending}
          hint={stats.pending > 0 ? "Awaiting community validation" : "No validations pending"}
        />
        <StatCard
          accent="primary"
          label="Full allocation"
          value={stats.fullyAllocated}
          hint="Both fertilizer and seeds"
        />
        <StatCard
          accent="maize"
          label="Redeemed"
          value={stats.redeemed}
          hint="Vouchers collected"
        />
      </Box>

      {/* ── Two-column layout: identity card + member accordion ──── */}
      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: { xs: "1fr", md: "320px 1fr" },
          gap: 2,
          alignItems: "start",
        }}
      >
        {/* Left rail: group identity + office-bearers */}
        <Stack spacing={2}>
          <IdentityCard group={group} />
          <OfficeBearersCard
            group={group}
            onOpenFarmer={(farmerId) => navigate(`/farmers/${farmerId}`)}
          />
        </Stack>

        {/* Right: member accordion */}
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            overflow: "hidden",
          }}
        >
          <Stack
            direction={{ xs: "column", sm: "row" }}
            alignItems={{ sm: "center" }}
            justifyContent="space-between"
            gap={1.5}
            sx={{ px: 2, py: 1.5, borderBottom: 1, borderColor: "divider" }}
          >
            <Box>
              <Typography
                sx={{
                  fontSize: 11,
                  fontWeight: 700,
                  letterSpacing: 0.6,
                  textTransform: "uppercase",
                  color: "text.secondary",
                }}
              >
                Members
              </Typography>
              <Typography sx={{ fontSize: 12, color: "text.disabled", mt: 0.25 }}>
                {filteredMembers.length === stats.total
                  ? `${stats.total} registered farmer${stats.total === 1 ? "" : "s"}`
                  : `${filteredMembers.length} of ${stats.total} shown`}
              </Typography>
            </Box>
            <TextField
              value={memberFilter}
              onChange={(e) => setMemberFilter(e.target.value)}
              placeholder="Search members…"
              size="small"
              sx={{
                width: { xs: "100%", sm: 240 },
                "& .MuiOutlinedInput-input": { padding: "6px 10px" },
              }}
              InputProps={{
                startAdornment: (
                  <InputAdornment position="start" sx={{ mr: 0.5 }}>
                    <SearchIcon sx={{ fontSize: 16, color: "text.disabled" }} />
                  </InputAdornment>
                ),
              }}
            />
          </Stack>

          {filteredMembers.length === 0 ? (
            <Box sx={{ py: 4 }}>
              {memberFilter ? (
                <EmptyState
                  icon={GroupsIcon}
                  size="compact"
                  title="No members match this search"
                  description={`No results for "${memberFilter}".`}
                  primary={{
                    label: "Clear search",
                    onClick: () => setMemberFilter(""),
                    variant: "outlined",
                  }}
                />
              ) : (
                <EmptyState
                  icon={GroupsIcon}
                  size="compact"
                  title="No farmers in this group yet"
                  description="Use 'Add member' above to register members. The group remains selected on the form so that several members can be added in succession."
                  primary={
                    canCreateFarmer
                      ? { label: "Add first member", onClick: () => setAddOpen(true) }
                      : undefined
                  }
                />
              )}
            </Box>
          ) : (
            <Box>
              {filteredMembers.map((m) => (
                <MemberAccordion
                  key={m.id}
                  member={m}
                  expanded={expanded === m.id}
                  onToggle={() => setExpanded(expanded === m.id ? null : m.id)}
                  canValidate={canValidateFarmer}
                  onAfterValidate={() => void load()}
                  navigate={navigate}
                />
              ))}
            </Box>
          )}
        </Box>
      </Box>

      <ConfirmDialog
        open={validateOpen}
        title="Validate group"
        message={`Confirm ${group.name} as a constituted group? Validation cannot be reversed — it confirms that the group has passed community validation. You will be recorded as the approver in the audit trail.`}
        confirmLabel="Validate"
        loading={validating}
        onConfirm={confirmValidate}
        onClose={() => setValidateOpen(false)}
      />

      <FarmerCreateDrawer
        open={addOpen}
        onClose={() => {
          setAddOpen(false);
          void load();
        }}
        group={{
          id: group.id,
          name: group.name,
          group_code: group.group_code,
          district: group.district
            ? { id: group.district.id, name: group.district.name, code: group.district.code }
            : null,
          epa: group.epa?.name ?? null,
          farmers_count: stats.total,
          max_members: group.max_members,
        }}
        takenRoles={takenOfficeRoles}
        onCreated={() => void load()}
      />
    </>
  );
}

/* ─────────────────────────────────────────────────────────────────────── */
/*  Stat card                                                              */
/* ─────────────────────────────────────────────────────────────────────── */

function StatCard({
  label,
  value,
  hint,
  accent,
}: {
  label: string;
  value: number;
  hint?: string;
  accent: "primary" | "success" | "warning" | "maize";
}) {
  const colour =
    accent === "success"
      ? "#1b5e20"
      : accent === "warning"
      ? "#8d6e00"
      : accent === "maize"
      ? "#8d6e00"
      : "#004f88";
  const tint =
    accent === "success"
      ? "rgba(46,125,32,0.06)"
      : accent === "warning"
      ? "rgba(249,168,37,0.10)"
      : accent === "maize"
      ? "rgba(249,168,37,0.08)"
      : "rgba(0,110,182,0.06)";

  return (
    <Box
      sx={{
        borderRadius: 2,
        border: 1,
        borderColor: "divider",
        bgcolor: "background.paper",
        px: 2,
        py: 1.5,
        position: "relative",
        overflow: "hidden",
      }}
    >
      <Box
        aria-hidden
        sx={{ position: "absolute", inset: 0, bgcolor: tint, pointerEvents: "none" }}
      />
      <Box sx={{ position: "relative" }}>
        <Typography
          sx={{
            fontSize: 10.5,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
          }}
        >
          {label}
        </Typography>
        <Typography
          sx={{
            fontFamily: '"Albert Sans", sans-serif',
            fontSize: { xs: 22, md: 26 },
            fontWeight: 800,
            color: colour,
            lineHeight: 1.1,
            mt: 0.5,
            fontVariantNumeric: "tabular-nums",
          }}
        >
          {value.toLocaleString()}
        </Typography>
        {hint && (
          <Typography sx={{ fontSize: 11, color: "text.secondary", mt: 0.25 }}>
            {hint}
          </Typography>
        )}
      </Box>
    </Box>
  );
}

/* ─────────────────────────────────────────────────────────────────────── */
/*  Identity card (left rail)                                              */
/* ─────────────────────────────────────────────────────────────────────── */

function IdentityCard({ group }: { group: GroupRecord }) {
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
      <Box sx={{ px: 2, py: 1.5, borderBottom: 1, borderColor: "divider", bgcolor: "rgba(0,110,182,0.04)" }}>
        <Typography
          sx={{
            fontSize: 10.5,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
          }}
        >
          Identity
        </Typography>
      </Box>
      <Stack spacing={1.5} sx={{ p: 2 }}>
        <Box>
          <Typography sx={{ fontSize: 11, color: "text.secondary" }}>Code</Typography>
          <Typography sx={{ fontSize: 13.5, fontFamily: "monospace", fontWeight: 600 }}>
            {group.group_code}
          </Typography>
        </Box>
        <Stack direction="row" gap={1} flexWrap="wrap">
          <Chip
            size="small"
            label={GROUP_TYPE_LABELS[group.type]}
            variant="outlined"
            sx={{ fontSize: 11, height: 22 }}
          />
          <Chip
            size="small"
            color={group.status === "ACTIVE" ? "success" : "default"}
            label={group.status === "ACTIVE" ? "Active" : "Suspended"}
            sx={{ fontSize: 11, height: 22 }}
          />
          <Tooltip title="Members are texted in this language unless they chose their own">
            <Chip
              size="small"
              icon={<TranslateIcon sx={{ fontSize: 14 }} />}
              label={group.language_label ?? SMS_LANGUAGE_LABELS[group.language] ?? group.language}
              variant="outlined"
              sx={{ fontSize: 11, height: 22 }}
            />
          </Tooltip>
          <Chip
            size="small"
            color={group.validation_status === "VALIDATED" ? "primary" : "warning"}
            variant={group.validation_status === "VALIDATED" ? "filled" : "outlined"}
            icon={
              group.validation_status === "VALIDATED" ? (
                <VerifiedIcon sx={{ fontSize: 12 }} />
              ) : undefined
            }
            label={group.validation_status === "VALIDATED" ? "Validated" : "Pending"}
            sx={{ fontSize: 11, height: 22 }}
          />
        </Stack>
        <Divider />
        <Box>
          <Typography sx={{ fontSize: 11, color: "text.secondary" }}>District</Typography>
          {group.district ? (
            <>
              <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                {group.district.name}
              </Typography>
              <Typography
                sx={{ fontSize: 11, color: "text.disabled", fontFamily: "monospace", mt: 0.25 }}
              >
                {group.district.code} · vote {group.district.vote_code}
              </Typography>
            </>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>—</Typography>
          )}
        </Box>
        <Box>
          <Typography sx={{ fontSize: 11, color: "text.secondary" }}>EPA</Typography>
          <Typography sx={{ fontSize: 13.5 }}>{group.epa?.name ?? "—"}</Typography>
        </Box>
        {group.validated_at && (
          <>
            <Divider />
            <Box>
              <Typography sx={{ fontSize: 11, color: "text.secondary" }}>Validated at</Typography>
              <Typography sx={{ fontSize: 12.5 }}>
                {new Date(group.validated_at).toLocaleString()}
              </Typography>
            </Box>
          </>
        )}
      </Stack>
    </Box>
  );
}

/* ─────────────────────────────────────────────────────────────────────── */
/*  Office-bearers card (left rail)                                        */
/* ─────────────────────────────────────────────────────────────────────── */

/**
 * Every office gets a row, held or not. A vacancy is the thing an officer has
 * to act on, so hiding empty slots would hide the only actionable state.
 */
function OfficeBearersCard({
  group,
  onOpenFarmer,
}: {
  group: GroupRecord;
  onOpenFarmer: (farmerId: string) => void;
}) {
  const vacancies = group.leadership_missing.length;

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
          px: 2, py: 1.5,
          borderBottom: 1, borderColor: "divider",
          bgcolor: "rgba(0,110,182,0.04)",
          display: "flex", alignItems: "center", justifyContent: "space-between", gap: 1,
        }}
      >
        <Typography
          sx={{
            fontSize: 10.5,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
          }}
        >
          Office-bearers
        </Typography>
        {vacancies > 0 && (
          <Chip
            size="small"
            color="warning"
            label={`${vacancies} vacant`}
            sx={{ fontSize: 10, height: 18, fontWeight: 700 }}
          />
        )}
      </Box>
      <Stack divider={<Divider />}>
        {OFFICE_ROLE_ORDER.map((role) => (
          <CompactBearer
            key={role}
            label={OFFICE_ROLE_LABEL[role]}
            bearer={group.office_bearers[role]}
            onOpen={onOpenFarmer}
          />
        ))}
      </Stack>
    </Box>
  );
}

function CompactBearer({
  label,
  bearer,
  onOpen,
}: {
  label: string;
  bearer: GroupOfficeBearer | null;
  onOpen: (farmerId: string) => void;
}) {
  return (
    <Box
      role={bearer ? "button" : undefined}
      onClick={bearer ? () => onOpen(bearer.farmer_id) : undefined}
      sx={{
        px: 2,
        py: 1.5,
        ...(bearer && {
          cursor: "pointer",
          "&:hover": { bgcolor: "rgba(0,110,182,0.04)" },
        }),
      }}
    >
      <Typography
        sx={{
          fontSize: 10,
          fontWeight: 700,
          letterSpacing: 0.5,
          textTransform: "uppercase",
          color: "text.disabled",
        }}
      >
        {label}
      </Typography>
      {bearer === null ? (
        <Typography sx={{ fontSize: 12, color: "text.disabled", fontStyle: "italic", mt: 0.25 }}>
          Not designated yet
        </Typography>
      ) : (
        <>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, mt: 0.25 }}>{bearer.name}</Typography>
          <Typography
            sx={{
              fontSize: 11, color: "text.secondary",
              fontFamily: "monospace", mt: 0.125,
            }}
          >
            {bearer.farmer_code} · {bearer.phone}
          </Typography>
        </>
      )}
    </Box>
  );
}

/* ─────────────────────────────────────────────────────────────────────── */
/*  Member accordion row                                                   */
/* ─────────────────────────────────────────────────────────────────────── */

function MemberAccordion({
  member,
  expanded,
  onToggle,
  canValidate,
  onAfterValidate,
  navigate,
}: {
  member: GroupRosterMember;
  expanded: boolean;
  onToggle: () => void;
  canValidate: boolean;
  onAfterValidate: () => void;
  navigate: ReturnType<typeof useNavigate>;
}) {
  const toast = useToast();
  const [anchorEl, setAnchorEl] = useState<HTMLElement | null>(null);
  const [busyStatus, setBusyStatus] = useState<ValidationStatus | null>(null);

  const setStatus = async (status: ValidationStatus) => {
    setAnchorEl(null);
    setBusyStatus(status);
    try {
      await changeFarmerValidation(member.id, status);
      toast.success(`${member.full_name} → ${VALIDATION_LABEL[status]}.`);
      onAfterValidate();
    } catch {
      toast.error("Could not update validation status.");
    } finally {
      setBusyStatus(null);
    }
  };

  return (
    <Accordion
      expanded={expanded}
      onChange={onToggle}
      disableGutters
      square
      elevation={0}
      sx={{
        borderTop: "none",
        borderBottom: 1,
        borderColor: "divider",
        "&:last-of-type": { borderBottom: "none" },
        "&:before": { display: "none" },
        "&.Mui-expanded": { bgcolor: "rgba(0,110,182,0.025)" },
      }}
    >
      <AccordionSummary
        expandIcon={<ExpandMoreIcon sx={{ fontSize: 18 }} />}
        sx={{
          minHeight: 64,
          px: 2,
          "& .MuiAccordionSummary-content": { my: 1.25, alignItems: "center", gap: 1.5 },
        }}
      >
        {/* Avatar */}
        <Box
          sx={{
            width: 36,
            height: 36,
            borderRadius: "50%",
            display: "grid",
            placeItems: "center",
            bgcolor: "rgba(0,110,182,0.10)",
            color: "primary.dark",
            fontSize: 12,
            fontWeight: 700,
            letterSpacing: 0.4,
            flexShrink: 0,
          }}
        >
          {initials(member.full_name)}
        </Box>

        <Box sx={{ minWidth: 0, flex: 1 }}>
          <Typography
            sx={{
              fontSize: 14,
              fontWeight: 700,
              color: "text.primary",
              lineHeight: 1.2,
              overflow: "hidden",
              textOverflow: "ellipsis",
              whiteSpace: "nowrap",
            }}
          >
            {member.full_name}
          </Typography>
          <Stack direction="row" gap={1.25} sx={{ mt: 0.25 }}>
            <Typography
              sx={{
                fontSize: 11.5,
                color: "text.secondary",
                fontFamily: "monospace",
              }}
            >
              {member.farmer_code}
            </Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.disabled" }}>
              · {member.gender === "F" ? "Female" : "Male"} · {member.age} yrs · HH {member.household_size}
            </Typography>
          </Stack>
        </Box>

        <Stack direction="row" gap={0.75} alignItems="center" sx={{ flexShrink: 0 }}>
          {member.office_role && (
            <Chip
              size="small"
              icon={<StarIcon sx={{ fontSize: 12 }} />}
              label={OFFICE_ROLE_LABEL[member.office_role]}
              sx={{
                fontSize: 10.5, height: 22, fontWeight: 700, letterSpacing: 0.3,
                bgcolor: "rgba(249,168,37,0.16)", color: "#8d6e00",
                "& .MuiChip-icon": { color: "#b67900" },
              }}
            />
          )}
          <Chip
            size="small"
            label={VALIDATION_LABEL[member.validation_status]}
            color={VALIDATION_COLOR[member.validation_status]}
            sx={{ fontSize: 10.5, height: 22, fontWeight: 700 }}
          />
          <Chip
            size="small"
            label={ALLOCATION_LABEL[member.allocation_status]}
            color={ALLOCATION_COLOR[member.allocation_status]}
            variant={member.allocation_status === "NONE" ? "outlined" : "filled"}
            sx={{ fontSize: 10.5, height: 22, fontWeight: 700 }}
          />
          {member.biometric_ref && (
            <Tooltip title="Biometric reference on file">
              <FingerprintIcon sx={{ fontSize: 16, color: "primary.main" }} />
            </Tooltip>
          )}
        </Stack>
      </AccordionSummary>

      <AccordionDetails sx={{ px: 2, py: 0, pb: 2 }}>
        <Box
          sx={{
            mt: 0,
            ml: { sm: 6.5 },
            display: "grid",
            gridTemplateColumns: { xs: "repeat(2, 1fr)", sm: "repeat(4, 1fr)" },
            gap: 1.5,
            mb: 1.5,
          }}
        >
          <Detail label="National ID" value={member.national_id} mono />
          <Detail
            label="Phone"
            value={
              <Stack direction="row" alignItems="center" gap={0.5}>
                <PhoneIcon sx={{ fontSize: 13, color: "text.disabled" }} />
                <Box sx={{ fontFamily: "monospace" }}>{member.phone}</Box>
              </Stack>
            }
          />
          <Detail
            label="Farm size"
            value={member.farm_size_ha != null ? `${member.farm_size_ha} ha` : "—"}
          />
          <Detail
            label="Disability"
            value={
              member.disability_status === "NONE"
                ? "None"
                : member.disability_status.charAt(0) +
                  member.disability_status.slice(1).toLowerCase()
            }
          />
        </Box>

        <Stack
          direction={{ xs: "column", sm: "row" }}
          gap={1}
          sx={{ ml: { sm: 6.5 } }}
        >
          <Button
            size="small"
            variant="outlined"
            color="inherit"
            startIcon={<LaunchIcon sx={{ fontSize: 14 }} />}
            onClick={() => navigate(`/farmers/${member.id}`)}
            sx={{ fontSize: 12 }}
          >
            Open farmer
          </Button>
          {canValidate && (
            <>
              <Button
                size="small"
                variant="outlined"
                color="inherit"
                startIcon={
                  busyStatus ? <CircularProgress size={12} /> : <GavelIcon sx={{ fontSize: 14 }} />
                }
                onClick={(e) => setAnchorEl(e.currentTarget)}
                disabled={busyStatus !== null}
                sx={{ fontSize: 12 }}
              >
                Set validation
              </Button>
              <Menu
                anchorEl={anchorEl}
                open={Boolean(anchorEl)}
                onClose={() => setAnchorEl(null)}
              >
                <MenuItem onClick={() => void setStatus("VALIDATED")}>Validate</MenuItem>
                <MenuItem onClick={() => void setStatus("REJECTED")}>Reject</MenuItem>
                <MenuItem onClick={() => void setStatus("DEREGISTERED")}>Deregister</MenuItem>
                <MenuItem onClick={() => void setStatus("PENDING")}>Reset to pending</MenuItem>
              </Menu>
            </>
          )}
          <Box sx={{ flex: 1 }} />
          <Tooltip title="More">
            <IconButton size="small" disabled>
              <MoreVertIcon sx={{ fontSize: 18 }} />
            </IconButton>
          </Tooltip>
        </Stack>
      </AccordionDetails>
    </Accordion>
  );
}

function Detail({
  label,
  value,
  mono,
}: {
  label: string;
  value: React.ReactNode;
  mono?: boolean;
}) {
  return (
    <Box>
      <Typography
        sx={{
          fontSize: 10,
          fontWeight: 700,
          letterSpacing: 0.5,
          textTransform: "uppercase",
          color: "text.disabled",
        }}
      >
        {label}
      </Typography>
      <Box
        sx={{
          fontSize: 13,
          fontWeight: 500,
          color: "text.primary",
          fontFamily: mono ? "monospace" : undefined,
          mt: 0.25,
        }}
      >
        {value}
      </Box>
    </Box>
  );
}

