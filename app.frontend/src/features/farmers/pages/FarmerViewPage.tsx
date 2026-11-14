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

const VALIDATION_COLOR: Record<ValidationStatus, "default" | "success" | "warning" | "error"> = {
  PENDING: "warning",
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
      <Box sx={{ display: "grid", gridTemplateColumns: { xs: "1fr", lg: "640px 1fr" }, gap: 2.5, alignItems: "start" }}>
      <Card>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={3}>
            <Box>
              <SectionTitle>Identity</SectionTitle>
              <Stack direction="row" spacing={3} sx={{ mb: 2 }}>
                {/*
                  The photograph first, and beside the name rather than
                  below it. It is there to be compared against a person or a
                  record, and a picture somebody has to scroll to find is a
                  picture nobody checks.
                */}
                <FarmerPhoto
                  farmerId={farmer.id}
                  hasPhoto={farmer.has_photo}
                  capturedAt={farmer.photo_captured_at}
                  width={132}
                />
              </Stack>
              <Stack spacing={2}>
                <Field label="Name">
                  <Typography>{farmer.full_name}</Typography>
                </Field>
                <Field label="Farmer code">
                  <Typography sx={{ fontFamily: "monospace" }}>{farmer.farmer_code}</Typography>
                </Field>
                <Field label="National ID">
                  <Typography sx={{ fontFamily: "monospace" }}>{farmer.national_id}</Typography>
                </Field>
                <Field label="Phone">
                  <Typography>{farmer.phone}</Typography>
                </Field>
                <Field label="SMS language">
                  <Typography>
                    {farmer.sms_language_label}
                    <Box component="span" sx={{ color: "text.secondary", fontSize: 12 }}>
                      {farmer.language ? " · selected by the farmer" : " · inherited from the group"}
                    </Box>
                  </Typography>
                </Field>
                <Field label="Validation">
                  <Chip
                    size="small"
                    color={VALIDATION_COLOR[farmer.validation_status]}
                    label={VALIDATION_LABEL[farmer.validation_status]}
                    sx={{ fontSize: 11, height: 22 }}
                  />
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
              {/* The farmer record exists to validate PMU's list, so the
                  line it was matched to is shown here, one click away. */}
              <SectionTitle>PMU beneficiary list</SectionTitle>
              {farmer.roster_status === "ON_LIST" && farmer.roster_entry ? (
                <Stack direction="row" spacing={1.5} alignItems="center">
                  <Chip size="small" color="success" label="On the list" sx={{ fontSize: 11, height: 22 }} />
                  <Typography sx={{ fontFamily: "monospace" }}>{farmer.roster_entry.serial ?? "—"}</Typography>
                  <Button size="small" onClick={() => navigate(`/roster?entry=${farmer.roster_entry!.id}`)}>
                    Open the line
                  </Button>
                </Stack>
              ) : (
                <Stack spacing={1}>
                  <Stack direction="row" spacing={1.5} alignItems="center">
                    <Chip
                      size="small"
                      color={farmer.roster_status === "TO_CHECK" ? "warning" : "default"}
                      variant="outlined"
                      label={farmer.roster_status === "TO_CHECK" ? "To check" : "Not on the list"}
                      sx={{ fontSize: 11, height: 22 }}
                    />
                    {can("roster.view") && (
                      <Button size="small" onClick={() => navigate(`/matching/${farmer.id}`)}>
                        Resolve
                      </Button>
                    )}
                  </Stack>
                  {farmer.roster_check_note && (
                    <Typography sx={{ color: "text.secondary", fontSize: 13 }}>{farmer.roster_check_note}</Typography>
                  )}
                </Stack>
              )}
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Group</SectionTitle>
              <Stack spacing={2}>
                <Field label="Group">
                  <Typography>{farmer.group?.name ?? "—"}</Typography>
                </Field>
                <Field label="Group code">
                  <Typography sx={{ fontFamily: "monospace" }}>{farmer.group?.group_code ?? "—"}</Typography>
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Location</SectionTitle>
              <Stack spacing={2}>
                <Field label="District">
                  <Typography>{farmer.group?.district?.name ?? "—"}</Typography>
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
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Demographics</SectionTitle>
              <Stack spacing={2}>
                <Field label="Gender">
                  <Typography>{farmer.gender === "M" ? "Male" : "Female"}</Typography>
                </Field>
                <Field label="Age">
                  <Typography>{farmer.age}</Typography>
                </Field>
                <Field label="Household size">
                  <Typography>{farmer.household_size}</Typography>
                </Field>
                <Field label="Disability">
                  <Typography sx={{ textTransform: "capitalize" }}>
                    {farmer.disability_status.toLowerCase()}
                  </Typography>
                </Field>
              </Stack>
            </Box>
          </Stack>
        </CardContent>
      </Card>

      {canAudit && (
        <Card>
          <CardContent sx={{ p: 3 }}>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
                mb: 2,
              }}
            >
              Activity
            </Typography>
            <ActivityFeed events={activity} loading={activityLoading} emptyMessage="No activity for this farmer yet." />
          </CardContent>
        </Card>
      )}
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
