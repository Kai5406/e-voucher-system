import type { ReactNode } from "react";
import { useCallback, useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import axios from "axios";
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  Divider,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import BlockIcon from "@mui/icons-material/esm/Block";
import { changeFarmerValidation, getFarmer } from "../api";
import FarmerPhoto from "../components/FarmerPhoto";
import PmuMatchCard from "../components/PmuMatchCard";
import FingerprintsCard from "../components/FingerprintsCard";
import FarmerVouchersCard from "../components/FarmerVouchersCard";
import RecaptureCard from "../components/RecaptureCard";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import ActivityFeed from "../../audit/components/ActivityFeed";
import { listAuditEventsForSubject } from "../../audit/api";
import type { AuditEvent as AuditEventT } from "../../audit/types";
import type { FarmerRecord, ValidationStatus } from "../types";

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <Box>
      <Typography
        sx={{
          fontSize: 11,
          textTransform: "uppercase",
          letterSpacing: 0.6,
          color: "text.secondary",
          fontWeight: 700,
          mb: 0.5,
        }}
      >
        {label}
      </Typography>
      <Box sx={{ fontSize: 14 }}>{children}</Box>
    </Box>
  );
}

function SectionTitle({ children }: { children: ReactNode }) {
  return (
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
      {children}
    </Typography>
  );
}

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

interface ActionSpec {
  status: ValidationStatus;
  label: string;
  icon: React.ReactNode;
  color: "success" | "error" | "inherit";
  dialogTitle: string;
  dialogBody: string;
}

const ACTIONS: ActionSpec[] = [
  {
    status: "VALIDATED",
    label: "Validate",
    icon: <CheckCircleIcon sx={{ fontSize: 16 }} />,
    color: "success",
    dialogTitle: "Validate farmer",
    dialogBody: "Mark this farmer as validated by the community / extension officer.",
  },
  {
    status: "REJECTED",
    label: "Reject",
    icon: <CancelIcon sx={{ fontSize: 16 }} />,
    color: "error",
    dialogTitle: "Reject farmer",
    dialogBody: "Reject this farmer's registration (e.g. duplicate or ineligible).",
  },
  {
    status: "DEREGISTERED",
    label: "Deregister",
    icon: <BlockIcon sx={{ fontSize: 16 }} />,
    color: "inherit",
    dialogTitle: "Deregister farmer",
    dialogBody: "Remove this farmer from the programme. Use for confirmed misconduct.",
  },
];

export default function FarmerViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("farmers.update");
  const canValidate = can("farmers.validate");
  const canAudit = can("audit.view");
  const [farmer, setFarmer] = useState<FarmerRecord | null>(null);
  const [activity, setActivity] = useState<AuditEventT[] | null>(null);
  const [activityLoading, setActivityLoading] = useState(false);
  const [pending, setPending] = useState<ActionSpec | null>(null);
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setFarmer(await getFarmer(id));
  }, [id]);

  const loadActivity = useCallback(async () => {
    if (!canAudit) return;
    setActivityLoading(true);
    try {
      setActivity(await listAuditEventsForSubject("farmer", id));
    } finally {
      setActivityLoading(false);
    }
  }, [canAudit, id]);

  useEffect(() => {
    void load();
    void loadActivity();
  }, [load, loadActivity]);

  const startAction = (action: ActionSpec) => {
    setActionError(null);
    setNote("");
    setPending(action);
  };

  const cancelAction = () => {
    setPending(null);
    setNote("");
    setActionError(null);
  };

  const confirmAction = async () => {
    if (!pending) return;
    setBusy(true);
    setActionError(null);
    try {
      await changeFarmerValidation(id, pending.status, note.trim() || undefined);
      await load();
      void loadActivity();
      toast.success(`Farmer ${pending.status.toLowerCase()}.`, {
        description: farmer?.full_name ?? undefined,
      });
      cancelAction();
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
        setActionError(data?.message ?? "Unable to change the validation status.");
      } else {
        setActionError("An unexpected error occurred.");
      }
    } finally {
      setBusy(false);
    }
  };

  if (!farmer) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  return (
    <>
      <PageHeader
        title={farmer.full_name}
        crumbs={[{ label: "Farmers", to: "/farmers" }, { label: farmer.full_name }]}
        actions={
          <Stack direction="row" spacing={1} flexWrap="wrap">
            {canValidate &&
              ACTIONS.map((action) => (
                <Button
                  key={action.status}
                  size="small"
                  variant={action.color === "inherit" ? "outlined" : "contained"}
                  color={action.color}
                  startIcon={action.icon}
                  disabled={farmer.validation_status === action.status}
                  onClick={() => startAction(action)}
                >
                  {action.label}
                </Button>
              ))}
            {canWrite && (
              <Button
                size="small"
                variant="text"
                color="inherit"
                startIcon={<EditIcon sx={{ fontSize: 16 }} />}
                onClick={() => navigate(`/farmers/${id}/edit`)}
              >
                Edit
              </Button>
            )}
          </Stack>
        }
      />
      {/* The summary first: who this is and where they stand, at a glance. */}
      <Card sx={{ mb: 2.5 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack direction={{ xs: "column", md: "row" }} spacing={3} alignItems={{ md: "flex-start" }}>
            {/*
              The photograph first, and beside the name rather than below it.
              It is there to be compared against a person or a record, and a
              picture somebody has to scroll to find is a picture nobody checks.
            */}
            <FarmerPhoto farmerId={farmer.id} hasPhoto={farmer.has_photo} capturedAt={farmer.photo_captured_at} width={150} />
            <Box sx={{ flex: 1, minWidth: 0 }}>
              <Typography sx={{ fontFamily: "'Albert Sans', sans-serif", fontSize: 26, fontWeight: 800, lineHeight: 1.2 }}>
                {farmer.full_name}
              </Typography>
              <Typography sx={{ fontFamily: "monospace", fontSize: 14, color: "text.secondary", mt: 0.5 }}>
                {farmer.farmer_code} · ID {farmer.national_id}
              </Typography>
              <Stack direction="row" spacing={1} sx={{ mt: 1.5 }} flexWrap="wrap" useFlexGap>
                <Chip
                  size="small"
                  color={VALIDATION_COLOR[farmer.validation_status]}
                  label={VALIDATION_LABEL[farmer.validation_status]}
                />
                <Chip
                  size="small"
                  color={farmer.roster_status === "ON_LIST" ? "success" : farmer.roster_status === "TO_CHECK" ? "warning" : "default"}
                  variant={farmer.roster_status === "ON_LIST" ? "filled" : "outlined"}
                  label={
                    farmer.roster_status === "ON_LIST"
                      ? `On the PMU list${farmer.roster_entry?.serial ? ` · ${farmer.roster_entry.serial}` : ""}`
                      : farmer.roster_status === "TO_CHECK"
                        ? "PMU list: to check"
                        : "Not on the PMU list"
                  }
                />
                <Chip
                  size="small"
                  color={
                    (farmer.fingerprint_count ?? 0) === 0
                      ? "error"
                      : (farmer.fingerprint_count ?? 0) >= (farmer.fingerprints_required ?? 3)
                        ? "success"
                        : "warning"
                  }
                  variant="outlined"
                  label={`Fingers ${farmer.fingerprint_count ?? 0} of ${farmer.fingerprints_required ?? 3}`}
                />
                <Chip size="small" variant="outlined" color={farmer.has_photo ? "default" : "error"} label={farmer.has_photo ? "Photo on file" : "No photo"} />
                {farmer.edited_on_web && <Chip size="small" color="secondary" variant="outlined" label="Edited on the web" />}
                {(farmer.recapture_count ?? 0) > 0 && (
                  <Chip size="small" color="info" label={`Recaptured${(farmer.recapture_count ?? 0) > 1 ? ` ×${farmer.recapture_count}` : ""}`} />
                )}
              </Stack>

              <Box
                sx={{
                  display: "grid",
                  gridTemplateColumns: { xs: "1fr 1fr", sm: "repeat(4, 1fr)" },
                  gap: 2,
                  mt: 2.5,
                }}
              >
                <Field label="Phone">
                  <Typography sx={{ fontFamily: "monospace" }}>{farmer.phone || "—"}</Typography>
                </Field>
                <Field label="Group">
                  <Typography>{farmer.group?.name ?? "—"}</Typography>
                </Field>
                <Field label="District">
                  <Typography>{farmer.group?.district?.name ?? "—"}</Typography>
                </Field>
                <Field label="Gender · age">
                  <Typography>
                    {farmer.gender === "M" ? "Male" : "Female"} · {farmer.age}
                  </Typography>
                </Field>
                <Field label="Registered">
                  <Typography sx={{ fontSize: 13.5 }}>{new Date(farmer.created_at).toLocaleString()}</Typography>
                  {farmer.registered_by && (
                    <Typography sx={{ fontSize: 12, color: "text.secondary" }}>by {farmer.registered_by.name}</Typography>
                  )}
                </Field>
                <Field label="Last updated">
                  <Typography sx={{ fontSize: 13.5 }}>{new Date(farmer.updated_at).toLocaleString()}</Typography>
                </Field>
                <Field label="GPS">
                  {farmer.gps_lat !== null && farmer.gps_lng !== null ? (
                    <Typography
                      component="a"
                      href={`https://www.openstreetmap.org/?mlat=${farmer.gps_lat}&mlon=${farmer.gps_lng}#map=16/${farmer.gps_lat}/${farmer.gps_lng}`}
                      target="_blank"
                      rel="noreferrer"
                      sx={{ fontFamily: "monospace", fontSize: 13, color: "primary.main" }}
                    >
                      {farmer.gps_lat.toFixed(5)}, {farmer.gps_lng.toFixed(5)}
                    </Typography>
                  ) : (
                    <Typography sx={{ color: "text.disabled" }}>—</Typography>
                  )}
                </Field>
                <Field label="Allocation">
                  <Typography sx={{ textTransform: "capitalize" }}>{(farmer.allocation_status ?? "NONE").toLowerCase()}</Typography>
                </Field>
              </Box>
            </Box>
          </Stack>
        </CardContent>
      </Card>

      <Box sx={{ display: "grid", gridTemplateColumns: { xs: "1fr", lg: "minmax(0, 1.2fr) minmax(0, 1fr)" }, gap: 2.5, alignItems: "start" }}>
        <Stack spacing={2.5}>
          <PmuMatchCard farmer={farmer} canSeeList={can("roster.view")} />
          <FingerprintsCard
            farmerId={farmer.id}
            canCapture={can("farmers.enrol_biometrics")}
            canRecapture={can("farmers.recapture_biometrics")}
          />
          <RecaptureCard farmerId={farmer.id} canAllow={can("farmers.allow_recapture")} />
          {can("vouchers.view") && <FarmerVouchersCard farmerId={farmer.id} />}
        </Stack>

        <Stack spacing={2.5}>
          <Card>
            <CardContent sx={{ p: 3 }}>
              <Stack spacing={3}>
                <Box>
                  <SectionTitle>Contact and validation</SectionTitle>
                  <Stack spacing={2}>
                    <Field label="SMS language">
                      <Typography>
                        {farmer.sms_language_label}
                        <Box component="span" sx={{ color: "text.secondary", fontSize: 12 }}>
                          {farmer.language ? " · selected by the farmer" : " · inherited from the group"}
                        </Box>
                      </Typography>
                    </Field>
                    <Field label="Validation">
                      <Typography>
                        {VALIDATION_LABEL[farmer.validation_status]}
                        {farmer.validated_by ? (
                          <Box component="span" sx={{ color: "text.secondary", fontSize: 12 }}>
                            {` · by ${farmer.validated_by.name}`}
                          </Box>
                        ) : null}
                      </Typography>
                    </Field>
                    {farmer.validation_note && (
                      <Field label="Validation note">
                        <Typography sx={{ color: "text.secondary" }}>{farmer.validation_note}</Typography>
                      </Field>
                    )}
                  </Stack>
                </Box>
                <Divider />
                <Box>
                  <SectionTitle>Location</SectionTitle>
                  <Box sx={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 2 }}>
                    <Field label="Group code">
                      <Typography sx={{ fontFamily: "monospace" }}>{farmer.group?.group_code ?? "—"}</Typography>
                    </Field>
                    <Field label="EPA">
                      <Typography>{farmer.group?.epa?.name ?? "—"}</Typography>
                    </Field>
                    <Field label="TA">
                      <Typography>{farmer.traditional_authority?.name ?? "—"}</Typography>
                    </Field>
                    <Field label="GVH">
                      <Typography>{farmer.group_village_head?.name ?? "—"}</Typography>
                    </Field>
                    <Field label="Village">
                      <Typography>{farmer.village?.name ?? "—"}</Typography>
                    </Field>
                    <Field label="Section">
                      <Typography>{farmer.section?.name ?? "—"}</Typography>
                    </Field>
                  </Box>
                </Box>
                <Divider />
                <Box>
                  <SectionTitle>Household</SectionTitle>
                  <Box sx={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 2 }}>
                    <Field label="Household size">
                      <Typography>{farmer.household_size}</Typography>
                    </Field>
                    <Field label="Farm size">
                      <Typography>{farmer.farm_size_ha !== null ? `${farmer.farm_size_ha} ha` : "—"}</Typography>
                    </Field>
                    <Field label="Disability">
                      <Typography sx={{ textTransform: "capitalize" }}>{farmer.disability_status.toLowerCase()}</Typography>
                    </Field>
                    <Field label="Office role">
                      <Typography sx={{ textTransform: "capitalize" }}>{farmer.office_role?.toLowerCase() ?? "Member"}</Typography>
                    </Field>
                  </Box>
                </Box>
              </Stack>
            </CardContent>
          </Card>

          {canAudit && (
            <Card>
              <CardContent sx={{ p: 3 }}>
                <SectionTitle>Activity</SectionTitle>
                <ActivityFeed events={activity} loading={activityLoading} emptyMessage="No activity for this farmer yet." />
              </CardContent>
            </Card>
          )}
        </Stack>
      </Box>

      <Dialog open={Boolean(pending)} onClose={busy ? undefined : cancelAction} maxWidth="xs" fullWidth>
        <DialogTitle>{pending?.dialogTitle}</DialogTitle>
        <DialogContent>
          <DialogContentText sx={{ mb: 2 }}>{pending?.dialogBody}</DialogContentText>
          {actionError && (
            <Alert severity="error" sx={{ mb: 2 }}>
              {actionError}
            </Alert>
          )}
          <TextField
            label="Note (optional)"
            multiline
            rows={3}
            fullWidth
            value={note}
            onChange={(event) => setNote(event.target.value)}
            placeholder="Reason or context for the audit log…"
          />
        </DialogContent>
        <DialogActions sx={{ px: 3, pb: 2 }}>
          <Button onClick={cancelAction} color="inherit" disabled={busy}>
            Cancel
          </Button>
          <Button
            variant="contained"
            color={pending?.color === "inherit" ? "primary" : (pending?.color ?? "primary")}
            disabled={busy}
            onClick={confirmAction}
          >
            {busy ? "Saving…" : `Confirm`}
          </Button>
        </DialogActions>
      </Dialog>
    </>
  );
}
