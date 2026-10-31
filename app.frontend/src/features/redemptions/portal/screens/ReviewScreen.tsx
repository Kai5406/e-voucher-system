import { useEffect, useMemo, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Checkbox,
  Chip,
  CircularProgress,
  FormControl,
  FormControlLabel,
  InputLabel,
  MenuItem,
  Radio,
  RadioGroup,
  Select,
  Stack,
  Typography,
} from "@mui/material";
import ArrowBackIcon from "@mui/icons-material/esm/ArrowBack";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import WarningAmberIcon from "@mui/icons-material/esm/WarningAmber";
import GateChecklist from "../components/GateChecklist";
import VerificationPanel, { type VerificationChoice } from "../components/VerificationPanel";
import { useAuth } from "../../../../context/AuthContext";
import type { CollectedBy, LookupResult, VerificationMethod } from "../types";
import { PACKAGE_TYPE_LABELS, PACKAGE_TYPE_TONES, type PackageTypeTone } from "../../../packages/types";

export interface RedemptionChoice {
  /** Package item ids to hand over now; undefined = everything outstanding. */
  items?: string[];
  collected_by: CollectedBy;
  collected_by_farmer_id?: string;
  /** How the collector was proved. The server refuses a hand-over without it. */
  verification_method: VerificationMethod;
  verification_note?: string;
  /**
   * The server's record that it served this beneficiary's template a moment
   * ago. A FINGERPRINT claim without one is refused, which is what stops the
   * method being a checkbox.
   */
  verification_ticket_id?: string;
  verification_score?: number;
  verification_finger?: string;
}

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((p) => p[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

function formatDate(iso: string | null): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString(undefined, {
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

const TYPE_LABEL: Record<string, string> = PACKAGE_TYPE_LABELS;

const TYPE_COLOR: Record<string, PackageTypeTone> = PACKAGE_TYPE_TONES;

const STATUS_TONE: Record<
  string,
  { label: string; bg: string; fg: string; border: string }
> = {
  ISSUED: {
    label: "Ready to redeem",
    bg: "rgba(0,110,182,0.08)",
    fg: "#004f88",
    border: "rgba(0,110,182,0.25)",
  },
  PARTIALLY_REDEEMED: {
    label: "Partially collected — inputs outstanding",
    bg: "rgba(0,110,182,0.08)",
    fg: "#004f88",
    border: "rgba(0,110,182,0.25)",
  },
  REDEEMED: {
    label: "Already redeemed",
    bg: "rgba(245,124,0,0.08)",
    fg: "#e65100",
    border: "rgba(245,124,0,0.25)",
  },
  CANCELLED: {
    label: "Cancelled",
    bg: "rgba(28,43,31,0.06)",
    fg: "#37474f",
    border: "rgba(28,43,31,0.15)",
  },
  EXPIRED: {
    label: "Expired",
    bg: "rgba(198,40,40,0.08)",
    fg: "#b71c1c",
    border: "rgba(198,40,40,0.25)",
  },
};

interface ReviewScreenProps {
  result: LookupResult;
  onBack: () => void;
  onConfirm: (choice: RedemptionChoice) => void;
  busy: boolean;
  error: string | null;
}

const OFFICE_LABEL: Record<string, string> = {
  CHAIRPERSON: "Chairperson",
  SECRETARY: "Secretary",
  TREASURER: "Treasurer",
};

export default function ReviewScreen({
  result,
  onBack,
  onConfirm,
  busy,
  error,
}: ReviewScreenProps) {
  const {
    voucher,
    farmer,
    package: pkg,
    season,
    redemption,
    redemptions,
    group_leaders: leaders,
    dealer_match,
    verification,
    gates,
    ready_to_redeem,
  } = result;
  const { can } = useAuth();

  const tone = STATUS_TONE[voucher.status] ?? STATUS_TONE.ISSUED;
  const open = voucher.status === "ISSUED" || voucher.status === "PARTIALLY_REDEEMED";
  const districtMismatch = dealer_match && !dealer_match.matches && open;

  // What is being handed over on this visit. Everything outstanding is
  // ticked by default — the common case — and a package that does not allow
  // partial collection cannot be un-ticked, only looked at.
  const outstanding = useMemo(
    () => (pkg?.items ?? []).filter((i) => !i.collected).map((i) => i.id),
    [pkg],
  );
  const partial = Boolean(pkg?.allows_partial_redemption);
  const [selected, setSelected] = useState<string[]>(outstanding);
  useEffect(() => setSelected(outstanding), [outstanding]);

  const toggle = (id: string) =>
    setSelected((cur) => (cur.includes(id) ? cur.filter((x) => x !== id) : [...cur, id]));

  // Who is standing at the counter. A leader collecting for a member is the
  // fallback when the farmer cannot be verified in person, and it goes on
  // the record — which is why it is a choice here and not a note.
  const [collectedBy, setCollectedBy] = useState<CollectedBy>("FARMER");
  const [leaderId, setLeaderId] = useState<string>("");

  // How the person at the counter was checked. Nothing is pre-selected: a
  // default here would be a check nobody performed, recorded as one.
  const [checked, setChecked] = useState<VerificationChoice>({ method: null, note: "" });

  // Whoever is actually standing there is who has to be proved. When a leader
  // collects for a member, it is the LEADER's identity that matters — the
  // member is not present and their finger is not available.
  const leader = leaders.find((l) => l.id === leaderId) ?? null;
  const subjectName =
    collectedBy === "GROUP_LEADER" ? (leader?.full_name ?? "The group leader") : (farmer?.full_name ?? "The farmer");
  const subjectFingers =
    collectedBy === "GROUP_LEADER"
      ? (leaderId ? (verification.leader_fingers[leaderId] ?? []) : [])
      : verification.beneficiary_fingers;
  const subjectId = collectedBy === "GROUP_LEADER" ? (leaderId || null) : (farmer?.id ?? null);

  /*
   * Changing who is collecting throws away the check already done.
   *
   * A fingerprint ticket names one beneficiary, and the server refuses one
   * issued for somebody else - but it would refuse it at Confirm-time, with a
   * queue waiting, rather than here where the choice was made. The same goes
   * for a card check: it was performed on a different person.
   */
  useEffect(() => {
    setChecked({ method: null, note: "" });
  }, [collectedBy, leaderId]);

  const nothingChosen = selected.length === 0;
  const leaderMissing = collectedBy === "GROUP_LEADER" && !leaderId;
  const allOutstanding = selected.length === outstanding.length;
  const notChecked = checked.method === null;
  const overrideNoteMissing = checked.method === "OVERRIDE" && checked.note.trim().length < 10;

  const confirm = () => {
    if (checked.method === null) return;
    onConfirm({
      items: allOutstanding ? undefined : selected,
      collected_by: collectedBy,
      collected_by_farmer_id: collectedBy === "GROUP_LEADER" ? leaderId : undefined,
      verification_method: checked.method,
      verification_note: checked.note.trim() || undefined,
      verification_ticket_id: checked.ticketId,
      verification_score: checked.score,
      verification_finger: checked.finger,
    });
  };

  return (
    <Stack spacing={2.5}>
      {/* Header banner */}
      <Box
        sx={{
          borderRadius: 3,
          overflow: "hidden",
          border: 1,
          borderColor: tone.border,
          bgcolor: tone.bg,
        }}
      >
        <Stack
          direction={{ xs: "column", sm: "row" }}
          alignItems={{ sm: "center" }}
          justifyContent="space-between"
          gap={1.5}
          sx={{ px: 3, py: 2 }}
        >
          <Box>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: tone.fg,
                opacity: 0.8,
              }}
            >
              {tone.label}
            </Typography>
            <Typography
              sx={{
                fontFamily: "monospace",
                fontSize: 22,
                fontWeight: 800,
                letterSpacing: 1,
                color: tone.fg,
                mt: 0.25,
              }}
            >
              {voucher.code}
            </Typography>
          </Box>
          <Stack direction="row" spacing={1} alignItems="center">
            <Chip
              size="small"
              color={TYPE_COLOR[voucher.package_type]}
              label={TYPE_LABEL[voucher.package_type]}
              sx={{ fontWeight: 600 }}
            />
            {season && (
              <Chip
                size="small"
                variant="outlined"
                label={`Season ${season.name}`}
                sx={{ fontWeight: 600 }}
              />
            )}
          </Stack>
        </Stack>
      </Box>

      {/* Body grid: farmer + package */}
      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: { xs: "1fr", md: "1fr 1.1fr" },
          gap: 2,
        }}
      >
        {/* Farmer card */}
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            p: 2.5,
          }}
        >
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
              mb: 1.5,
            }}
          >
            Beneficiary
          </Typography>
          {farmer ? (
            <Stack spacing={2}>
              <Stack direction="row" spacing={1.5} alignItems="center">
                <Box
                  sx={{
                    width: 48,
                    height: 48,
                    borderRadius: "50%",
                    display: "grid",
                    placeItems: "center",
                    bgcolor: "rgba(0,110,182,0.12)",
                    color: "primary.dark",
                    fontSize: 16,
                    fontWeight: 700,
                    lineHeight: 1,
                    flexShrink: 0,
                  }}
                >
                  {initials(farmer.full_name)}
                </Box>
                <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                  <Typography sx={{ fontSize: 16, fontWeight: 700, lineHeight: 1.25 }}>
                    {farmer.full_name}
                  </Typography>
                  <Typography
                    sx={{
                      fontSize: 12,
                      color: "text.secondary",
                      fontFamily: "monospace",
                      lineHeight: 1.3,
                    }}
                  >
                    {farmer.farmer_code} · {farmer.phone}
                  </Typography>
                </Box>
              </Stack>

              {farmer.group && (
                <Box
                  sx={{
                    display: "flex",
                    alignItems: "center",
                    gap: 0.75,
                    fontSize: 13,
                    color: "text.secondary",
                  }}
                >
                  <LocationOnIcon sx={{ fontSize: 16, color: "text.disabled" }} />
                  <Typography sx={{ fontSize: 13 }}>
                    <Box component="span" sx={{ color: "text.primary", fontWeight: 600 }}>
                      {farmer.group.name}
                    </Box>{" "}
                    · {farmer.group.district}
                    {farmer.village ? `, ${farmer.village}` : farmer.group.epa ? `, ${farmer.group.epa}` : ""}
                  </Typography>
                </Box>
              )}

              <Stack direction="row" gap={0.75} sx={{ flexWrap: "wrap" }}>
                <Chip
                  size="small"
                  label={farmer.gender === "M" ? "Male" : "Female"}
                  variant="outlined"
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
                <Chip
                  size="small"
                  label={`${farmer.age} yrs`}
                  variant="outlined"
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
                <Chip
                  size="small"
                  label={`HH ${farmer.household_size}`}
                  variant="outlined"
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
              </Stack>
            </Stack>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
              No farmer linked to this voucher.
            </Typography>
          )}
        </Box>

        {/* Package card */}
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            p: 2.5,
          }}
        >
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
              mb: 1.5,
            }}
          >
            Package — inputs to issue
          </Typography>
          {pkg ? (
            <Stack spacing={1.5}>
              <Typography sx={{ fontSize: 16, fontWeight: 700 }}>{pkg.name}</Typography>
              {pkg.items.length === 0 ? (
                <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
                  No items listed on this package.
                </Typography>
              ) : (
                <Stack spacing={0.75}>
                  {open && (
                    <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                      {partial
                        ? "This package may be collected over more than one visit. Untick any input the farmer is not collecting today."
                        : "This package must be collected in a single visit. All inputs below will be issued now."}
                    </Typography>
                  )}
                  {pkg.items.map((item) => {
                    const ticked = selected.includes(item.id);
                    const disabled = item.collected || !open || !partial;
                    return (
                      <Stack
                        key={item.id}
                        direction="row"
                        alignItems="center"
                        sx={{
                          px: 1,
                          py: 0.5,
                          borderRadius: 1.5,
                          bgcolor: item.collected ? "rgba(28,43,31,0.04)" : "rgba(0,110,182,0.04)",
                          border: 1,
                          borderColor: item.collected ? "rgba(28,43,31,0.10)" : "rgba(0,110,182,0.10)",
                          opacity: item.collected ? 0.7 : 1,
                        }}
                      >
                        {open && (
                          <Checkbox
                            size="small"
                            checked={item.collected ? false : ticked}
                            disabled={disabled}
                            onChange={() => toggle(item.id)}
                            inputProps={{ "aria-label": `Hand over ${item.input_name}` }}
                          />
                        )}
                        <Box sx={{ flex: 1, py: 0.5 }}>
                          <Typography
                            sx={{
                              fontSize: 13.5,
                              fontWeight: 600,
                              textDecoration: item.collected ? "line-through" : "none",
                            }}
                          >
                            {item.input_name}
                          </Typography>
                          {item.collected && (
                            <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
                              Collected {formatDate(item.collected_at)}
                              {item.collected_at_shop ? ` at ${item.collected_at_shop}` : ""}
                            </Typography>
                          )}
                        </Box>
                        <Typography
                          sx={{
                            fontSize: 13.5,
                            fontWeight: 800,
                            color: item.collected ? "text.disabled" : "primary.dark",
                            fontVariantNumeric: "tabular-nums",
                            pr: 1,
                          }}
                        >
                          {item.quantity} {item.unit}
                        </Typography>
                      </Stack>
                    );
                  })}
                  {open && partial && nothingChosen && (
                    <Typography sx={{ fontSize: 12.5, color: "error.main" }}>
                      Select at least one input to issue.
                    </Typography>
                  )}
                </Stack>
              )}
            </Stack>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
              No package linked.
            </Typography>
          )}
        </Box>
      </Box>

      {/* Gates */}
      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          p: 2.5,
        }}
      >
        <Typography
          sx={{
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
            mb: 1.25,
          }}
        >
          Readiness checks
        </Typography>
        <GateChecklist gates={gates} />
        {districtMismatch && (
          <Alert
            severity="warning"
            icon={<WarningAmberIcon fontSize="inherit" />}
            sx={{ mt: 2, fontSize: 13 }}
          >
            District mismatch — this farmer is registered in{" "}
            <strong>{dealer_match!.farmer_district}</strong>, but your shop is in{" "}
            <strong>{dealer_match!.dealer_district}</strong>. Verify identity before redeeming.
          </Alert>
        )}
        {redemptions.length > 0 && (
          <Alert severity={voucher.status === "REDEEMED" ? "info" : "warning"} sx={{ mt: 2, fontSize: 13 }}>
            <Typography sx={{ fontSize: 13, fontWeight: 700, mb: 0.5 }}>
              {voucher.status === "REDEEMED"
                ? "Fully redeemed."
                : `${redemptions.length} of ${pkg?.items.length ?? redemptions.length} inputs collected so far.`}
            </Typography>
            {/* One line per input handed over — each is its own transaction. */}
            <Stack spacing={0.25}>
              {redemptions.map((row) => (
                <Typography key={row.id} sx={{ fontSize: 12.5 }}>
                  <strong>{`${row.input_name} ${row.quantity}${row.unit}`}</strong>
                  {" — "}
                  {formatDate(row.redeemed_at)}
                  {row.dealer ? ` at ${row.dealer.shop_name}` : ""}
                  {row.collected_by === "GROUP_LEADER" && row.collector
                    ? ` · collected by ${row.collector.full_name}${
                        row.collector.office_role ? ` (${OFFICE_LABEL[row.collector.office_role] ?? row.collector.office_role})` : ""
                      }`
                    : ""}
                </Typography>
              ))}
            </Stack>
          </Alert>
        )}
        {!redemptions.length && voucher.status === "REDEEMED" && redemption && (
          <Alert severity="info" sx={{ mt: 2, fontSize: 13 }}>
            Already redeemed on <strong>{formatDate(redemption.redeemed_at)}</strong>.
          </Alert>
        )}
      </Box>

      {/* Who is collecting */}
      {open && (
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            p: 2.5,
          }}
        >
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
              mb: 1,
            }}
          >
            Who is collecting
          </Typography>
          <RadioGroup
            row
            value={collectedBy}
            onChange={(_, v) => setCollectedBy(v as CollectedBy)}
          >
            <FormControlLabel
              value="FARMER"
              control={<Radio size="small" />}
              label={<Typography sx={{ fontSize: 13.5 }}>{farmer?.full_name ?? "The farmer"} in person</Typography>}
            />
            <FormControlLabel
              value="GROUP_LEADER"
              control={<Radio size="small" />}
              disabled={leaders.length === 0}
              label={<Typography sx={{ fontSize: 13.5 }}>A group office bearer</Typography>}
            />
          </RadioGroup>
          {leaders.length === 0 && (
            <Typography sx={{ fontSize: 12.5, color: "text.secondary", mt: 0.5 }}>
              This group has no validated office bearers on record, so only the farmer can collect.
            </Typography>
          )}
          {collectedBy === "GROUP_LEADER" && (
            <Stack spacing={1} sx={{ mt: 1.5 }}>
              <FormControl size="small" fullWidth>
                <InputLabel id="collector-label">Group leader</InputLabel>
                <Select
                  labelId="collector-label"
                  label="Group leader"
                  value={leaderId}
                  onChange={(e) => setLeaderId(String(e.target.value))}
                >
                  {leaders.map((l) => (
                    <MenuItem key={l.id} value={l.id}>
                      {l.full_name} — {OFFICE_LABEL[l.office_role] ?? l.office_role} · ID {l.national_id}
                    </MenuItem>
                  ))}
                </Select>
              </FormControl>
              <Alert severity="warning" sx={{ fontSize: 12.5 }}>
                Verify the group leader's own ID card. The farmer will be notified by SMS of the
                leader's name, so that any unauthorised collection can be reported.
              </Alert>
            </Stack>
          )}
        </Box>
      )}

      {/* Sits after "who is collecting" on purpose: the answer to that
          question decides whose identity has to be proved. */}
      {open && (
        <VerificationPanel
          subjectId={subjectId}
          verification={verification}
          subjectName={subjectName}
          subjectFingers={subjectFingers}
          value={checked}
          onChange={setChecked}
          mayOverride={can("redemptions.override_verification")}
          disabled={busy}
        />
      )}

      {error && <Alert severity="error">{error}</Alert>}

      {/* Action bar */}
      <Stack
        direction={{ xs: "column-reverse", sm: "row" }}
        spacing={1.5}
        sx={{ pt: 0.5 }}
      >
        <Button
          variant="text"
          color="inherit"
          startIcon={<ArrowBackIcon />}
          onClick={onBack}
          disabled={busy}
          sx={{ fontWeight: 600 }}
        >
          Look up another voucher
        </Button>
        <Box sx={{ flex: 1 }} />
        <Button
          variant="contained"
          size="large"
          color="primary"
          startIcon={busy ? <CircularProgress size={16} color="inherit" /> : <CheckCircleIcon />}
          disabled={
            !ready_to_redeem || busy || nothingChosen || leaderMissing || notChecked || overrideNoteMissing
          }
          onClick={confirm}
          sx={{ fontWeight: 700, fontSize: 14, py: 1.25, minWidth: 220 }}
        >
          {busy
            ? "Redeeming…"
            : allOutstanding
              ? "Confirm redemption"
              : `Hand over ${selected.length} of ${outstanding.length}`}
        </Button>
      </Stack>
    </Stack>
  );
}
