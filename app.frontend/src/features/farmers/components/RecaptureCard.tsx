import { useCallback, useEffect, useState } from "react";
import axios from "axios";
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Checkbox,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Divider,
  FormControlLabel,
  FormGroup,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import HistoryIcon from "@mui/icons-material/esm/History";
import {
  allowRecapture,
  getRecaptureTrail,
  revokeRecapture,
  type FarmerRevision,
  type RecapturePart,
  type RecaptureTrail,
} from "../api";

const PART_LABEL: Record<RecapturePart, string> = {
  DETAILS: "Details",
  PHOTO: "Photo",
  FINGERPRINTS: "Fingerprints",
};

const PART_HELP: Record<RecapturePart, string> = {
  DETAILS: "Name, National ID, phone, gender, age, household, FO, location, GPS and the PMU line",
  PHOTO: "The portrait",
  FINGERPRINTS: "The whole set: the old fingers are removed when the first new one is saved",
};

const FIELD_LABEL: Record<string, string> = {
  full_name: "Name",
  national_id: "National ID",
  phone: "Phone",
  phone_belongs_to: "Phone belongs to",
  phone_owner_name: "Phone owner",
  language: "Language",
  gender: "Gender",
  age: "Age",
  household_size: "Household size",
  farm_size_ha: "Farm size (ha)",
  disability_status: "Disability",
  group_id: "FO group",
  ta_id: "TA",
  gvh_id: "GVH",
  village_id: "Village",
  section_id: "Section",
  gps_lat: "GPS latitude",
  gps_lng: "GPS longitude",
  pmu_line: "PMU line",
};

/**
 * Controlled recapture for one farmer.
 *
 * Instead of deleting a record with a mistake, somebody allowed to opens it
 * for the field to redo the parts that are wrong. The phone (or the desk, for
 * fingers) then redoes them on the same farmer, and every change is listed
 * here, old beside new, with who allowed it and who did it.
 */
export default function RecaptureCard({ farmerId, canAllow }: { farmerId: string; canAllow: boolean }) {
  const [trail, setTrail] = useState<RecaptureTrail | null>(null);
  const [open, setOpen] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    getRecaptureTrail(farmerId)
      .then(setTrail)
      .catch(() => undefined);
  }, [farmerId]);

  useEffect(load, [load]);

  const revoke = async () => {
    if (!trail?.active) return;
    try {
      await revokeRecapture(trail.active.id);
      load();
    } catch {
      setError("Unable to cancel the recapture.");
    }
  };

  const active = trail?.active ?? null;

  return (
    <Card>
      <CardContent sx={{ p: 3 }}>
        <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 2 }}>
          <Stack direction="row" spacing={1} alignItems="center">
            <HistoryIcon sx={{ fontSize: 18, color: "text.secondary" }} />
            <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
              Recapture
            </Typography>
            {(trail?.revisions.length ?? 0) > 0 && (
              <Chip size="small" color="info" variant="outlined" label={`${trail!.revisions.length} change${trail!.revisions.length === 1 ? "" : "s"}`} />
            )}
          </Stack>
          {canAllow && !active && (
            <Button size="small" variant="outlined" onClick={() => setOpen(true)}>
              Allow recapture
            </Button>
          )}
        </Stack>

        {error && (
          <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
            {error}
          </Alert>
        )}

        {active && (
          <Alert
            severity="warning"
            sx={{ mb: 2 }}
            action={
              canAllow ? (
                <Button color="inherit" size="small" onClick={() => void revoke()}>
                  Cancel
                </Button>
              ) : undefined
            }
          >
            <Typography sx={{ fontWeight: 700, fontSize: 14 }}>
              {active.self_granted ? "Recapture started in the field" : "Recapture allowed"}:{" "}
              {active.scope.map((p) => PART_LABEL[p]).join(", ")}
            </Typography>
            <Typography sx={{ fontSize: 13 }}>
              {active.reason}
              {active.granted_by ? ` (${active.granted_by})` : ""}. Open until{" "}
              {active.expires_at ? new Date(active.expires_at).toLocaleDateString() : "—"}.
              {active.done.length > 0 ? ` Done so far: ${active.done.map((p) => PART_LABEL[p]).join(", ")}.` : ""}
            </Typography>
          </Alert>
        )}

        {trail === null ? null : trail.revisions.length === 0 && !active ? (
          <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
            Nothing has been recaptured. If part of this record is wrong, allow a recapture instead of deleting it; the
            field redoes it on the same farmer and the change is kept here.
          </Typography>
        ) : (
          <Stack divider={<Divider flexItem />} spacing={1.5}>
            {trail.revisions.map((revision) => (
              <RevisionRow
                key={revision.id}
                revision={revision}
                reason={trail.permits.find((p) => p.id === revision.permit_id)?.reason ?? null}
                inField={trail.permits.find((p) => p.id === revision.permit_id)?.self_granted ?? false}
              />
            ))}
          </Stack>
        )}
      </CardContent>

      {open && (
        <AllowDialog
          farmerId={farmerId}
          onClose={() => setOpen(false)}
          onDone={() => {
            setOpen(false);
            load();
          }}
        />
      )}
    </Card>
  );
}

function RevisionRow({
  revision,
  reason,
  inField,
}: {
  revision: FarmerRevision;
  reason: string | null;
  inField: boolean;
}) {
  const changes = revision.changes;
  return (
    <Box>
      <Stack direction="row" spacing={1} alignItems="center" flexWrap="wrap" useFlexGap>
        <Chip size="small" label={PART_LABEL[revision.part]} />
        {revision.source === "WEB" && revision.permit_id === null ? (
          <Chip size="small" color="secondary" variant="outlined" label="Edited on the web" />
        ) : inField ? (
          <Chip size="small" color="warning" variant="outlined" label="Started in the field" />
        ) : (
          <Chip size="small" variant="outlined" label="Allowed by the office" />
        )}
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {[revision.by, revision.source === "HANDSET" ? "phone" : revision.source.toLowerCase(), revision.device, revision.at ? new Date(revision.at).toLocaleString() : null]
            .filter(Boolean)
            .join(" · ")}
        </Typography>
      </Stack>
      {reason && <Typography sx={{ fontSize: 12.5, color: "text.secondary", mt: 0.5 }}>Why: {reason}</Typography>}

      {revision.part === "DETAILS" && (
        <Box sx={{ display: "grid", gridTemplateColumns: "120px 1fr 1fr", gap: 0.75, mt: 1, fontSize: 13 }}>
          {Object.entries(changes).length === 0 ? (
            <Typography sx={{ fontSize: 13, color: "text.secondary", gridColumn: "1 / -1" }}>Confirmed with no change.</Typography>
          ) : (
            Object.entries(changes).map(([field, value]) => {
              const [before, after] = Array.isArray(value) ? value : [null, null];
              return (
                <Box key={field} sx={{ display: "contents" }}>
                  <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>{FIELD_LABEL[field] ?? field}</Typography>
                  <Typography sx={{ fontSize: 13, textDecoration: "line-through", color: "text.secondary", wordBreak: "break-word" }}>
                    {before === null || before === "" ? "—" : String(before)}
                  </Typography>
                  <Typography sx={{ fontSize: 13, fontWeight: 700, wordBreak: "break-word" }}>
                    {after === null || after === "" ? "—" : String(after)}
                  </Typography>
                </Box>
              );
            })
          )}
        </Box>
      )}
      {revision.part === "PHOTO" && (
        <Typography sx={{ fontSize: 13, mt: 0.75 }}>The photo was replaced. The old one is no longer on file.</Typography>
      )}
      {revision.part === "FINGERPRINTS" && Array.isArray(changes.removed) && (
        <Typography sx={{ fontSize: 13, mt: 0.75 }}>
          {changes.removed.length} finger{changes.removed.length === 1 ? "" : "s"} removed to be taken again:{" "}
          {(changes.removed as { finger: string }[]).map((f) => f.finger.replace(/_/g, " ").toLowerCase()).join(", ")}.
        </Typography>
      )}
    </Box>
  );
}

function AllowDialog({ farmerId, onClose, onDone }: { farmerId: string; onClose: () => void; onDone: () => void }) {
  const [parts, setParts] = useState<RecapturePart[]>([]);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const toggle = (part: RecapturePart) =>
    setParts((now) => (now.includes(part) ? now.filter((p) => p !== part) : [...now, part]));

  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      await allowRecapture(farmerId, parts, reason);
      onDone();
    } catch (e) {
      const data = axios.isAxiosError(e) ? (e.response?.data as { message?: string; errors?: Record<string, string[]> }) : undefined;
      setError((data?.errors && Object.values(data.errors)[0]?.[0]) ?? data?.message ?? "Not saved.");
      setBusy(false);
    }
  };

  return (
    <Dialog open onClose={busy ? undefined : onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Allow a recapture</DialogTitle>
      <DialogContent>
        <Typography sx={{ color: "text.secondary", mb: 2, fontSize: 14 }}>
          The field officer redoes the parts you tick, on this same farmer, the next time they scan this person's
          National ID. The permit lasts 7 days. Everything changed is kept on this page.
        </Typography>
        <FormGroup sx={{ mb: 2 }}>
          {(["DETAILS", "PHOTO", "FINGERPRINTS"] as RecapturePart[]).map((part) => (
            <FormControlLabel
              key={part}
              control={<Checkbox checked={parts.includes(part)} onChange={() => toggle(part)} />}
              label={
                <Box>
                  <Typography sx={{ fontWeight: 700, fontSize: 14 }}>{PART_LABEL[part]}</Typography>
                  <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>{PART_HELP[part]}</Typography>
                </Box>
              }
              sx={{ alignItems: "flex-start", mb: 1, "& .MuiCheckbox-root": { pt: 0.5 } }}
            />
          ))}
        </FormGroup>
        <TextField
          label="What was wrong"
          fullWidth
          multiline
          minRows={2}
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          placeholder="For example: photo and fingers of the wrong person"
          helperText="Recorded with your name, and shown to the field officer."
        />
        {error && (
          <Alert severity="error" sx={{ mt: 2 }}>
            {error}
          </Alert>
        )}
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={busy}>
          Cancel
        </Button>
        <Button variant="contained" onClick={() => void save()} disabled={busy || parts.length === 0 || reason.trim() === ""}>
          Allow recapture
        </Button>
      </DialogActions>
    </Dialog>
  );
}
