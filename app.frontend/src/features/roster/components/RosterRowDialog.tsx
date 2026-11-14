import { useCallback, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Divider,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import { useNavigate } from "react-router-dom";
import { discardRosterEntry, unbindRosterEntry } from "../api";
import { MATCH_STATE_COLOURS, type RosterEntry } from "../types";

/**
 * One line of PMU's list, in full.
 *
 * Two halves, side by side and deliberately not merged: **what PMU sent** and
 * **what the system made of it**. Somebody deciding whether a row is the
 * person in front of them needs to compare the two — "the list says TSBS757,
 * their card says H6AEQT1G" is the information that settles it.
 *
 * The two actions here are the ones that cannot be done from a handset:
 *
 *  - **Release** a claim. The farmer stays enrolled; only the link to this
 *    line goes. Used when a match turns out to be the wrong person.
 *  - **Set aside** a line, with a reason. A duplicate, somebody who moved
 *    away or died. The reason is required because this is what makes a listed
 *    beneficiary vanish from the worklist, and somebody will ask why.
 *
 * There is no "match" button. Matching happens at enrolment, with the
 * beneficiary present and their card in hand, which is the only place anybody
 * can actually tell.
 */
export default function RosterRowDialog({
  entry,
  onClose,
  onChanged,
}: {
  entry: RosterEntry | null;
  onClose: () => void;
  onChanged: () => void | Promise<void>;
}) {
  const navigate = useNavigate();
  const [reason, setReason] = useState("");
  const [mode, setMode] = useState<"view" | "discard" | "release">("view");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const close = useCallback(() => {
    setMode("view");
    setReason("");
    setError(null);
    setBusy(false);
    onClose();
  }, [onClose]);

  const act = useCallback(async () => {
    if (!entry) return;
    setBusy(true);
    setError(null);
    try {
      if (mode === "discard") {
        await discardRosterEntry(entry.id, reason);
      } else {
        await unbindRosterEntry(entry.id, reason || undefined);
      }
      await onChanged();
      close();
    } catch (caught) {
      setBusy(false);
      setError(
        caught instanceof Error ? caught.message : "The server rejected the request.",
      );
    }
  }, [close, entry, mode, onChanged, reason]);

  if (!entry) return null;

  return (
    <Dialog open onClose={busy ? undefined : close} maxWidth="sm" fullWidth>
      <DialogTitle sx={{ fontSize: 16, fontWeight: 700, pb: 1 }}>
        {entry.name ?? "(no name listed)"}
        <Chip
          size="small"
          label={entry.match_state_label}
          color={MATCH_STATE_COLOURS[entry.match_state]}
          variant={entry.match_state === "MATCHED" ? "filled" : "outlined"}
          sx={{ ml: 1, fontSize: 11, verticalAlign: "middle" }}
        />
      </DialogTitle>

      <DialogContent dividers>
        <Stack spacing={2}>
          <Section title="Source record (PMU)">
            <Row label="Name" value={entry.name} mono={false} />
            <Row label="National ID" value={entry.national_id} warn={!entry.national_id_well_formed} />
            <Row label="Gender" value={entry.gender} mono={false} />
            <Row label="Serial" value={entry.serial} />
            <Row label="FO" value={`${entry.fo_code ?? "—"} ${entry.fo_name ?? ""}`.trim()} mono={false} />
            <Row label="Section" value={entry.section_name} mono={false} />
            <Row label="EPA" value={entry.epa_name} mono={false} />
            <Row label="District" value={entry.district_name} mono={false} />
            <Row label="ADD" value={entry.add} mono={false} />
          </Section>

          <Section title="Interpreted values">
            <Row
              label="National ID"
              value={
                entry.national_id_well_formed
                  ? "8 letters or numbers (valid format)"
                  : "Not 8 letters or numbers. Verify against the National ID card."
              }
              mono={false}
              warn={!entry.national_id_well_formed}
            />
            <Row
              label="Gender"
              value={entry.resolved_gender ?? "Not recognised"}
              mono={false}
              warn={entry.resolved_gender === null}
            />
            <Row
              label="Location"
              value={
                entry.placed
                  ? "District, EPA and section resolved"
                  : "Section not resolved"
              }
              mono={false}
              warn={!entry.placed}
            />
          </Section>

          {entry.farmer && (
            <Section title="Verified as">
              <Row label="Beneficiary" value={entry.farmer.full_name} mono={false} />
              <Row label="Code" value={entry.farmer.farmer_code} />
              <Row label="National ID" value={entry.farmer.national_id} />
              <Row label="Method" value={entry.match_method_label} mono={false} />
              {entry.match_note && (
                <Row label="Note" value={entry.match_note} mono={false} />
              )}
              {entry.matched_by && (
                <Row label="Verified by" value={entry.matched_by.name} mono={false} />
              )}
              <Button size="small" sx={{ mt: 1 }} onClick={() => navigate(`/farmers/${entry.farmer!.id}`)}>
                Open the farmer record
              </Button>
            </Section>
          )}

          <Section title="Source location">
            <Row label="File" value={entry.source_file} mono={false} />
            <Row
              label="Sheet / row"
              value={`${entry.source_sheet ?? "—"} · row ${entry.source_row}`}
              mono={false}
            />
          </Section>

          {mode !== "view" && (
            <Box>
              <Divider sx={{ mb: 2 }} />
              <Typography sx={{ fontSize: 13.5, fontWeight: 700, mb: 0.5 }}>
                {mode === "discard" ? "Exclude this record" : "Release this claim"}
              </Typography>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 1.5 }}>
                {mode === "discard"
                  ? "This removes a listed beneficiary from the worklist. The reason is recorded in the audit trail."
                  : "The beneficiary remains enrolled, including fingerprints. Only the link to this record is removed."}
              </Typography>
              <TextField
                fullWidth
                multiline
                minRows={2}
                autoFocus
                label={mode === "discard" ? "Reason (required)" : "Reason"}
                value={reason}
                onChange={(event) => setReason(event.target.value)}
                placeholder={
                  mode === "discard"
                    ? "e.g. Duplicate of row 418 in the same FO"
                    : "e.g. Linked to the wrong beneficiary"
                }
              />
            </Box>
          )}

          {error && (
            <Alert severity="error" variant="outlined">
              <Typography sx={{ fontSize: 12.5 }}>{error}</Typography>
            </Alert>
          )}
        </Stack>
      </DialogContent>

      <DialogActions sx={{ px: 3, py: 2 }}>
        <Button onClick={close} disabled={busy}>
          {mode === "view" ? "Close" : "Back"}
        </Button>

        {mode === "view" ? (
          <>
            {entry.match_state === "MATCHED" && (
              <Button onClick={() => setMode("release")}>Release claim</Button>
            )}
            {entry.match_state !== "DISCARDED" &&
              entry.match_state !== "MATCHED" && (
                <Button color="warning" onClick={() => setMode("discard")}>
                  Exclude
                </Button>
              )}
          </>
        ) : (
          <Button
            variant="contained"
            color={mode === "discard" ? "warning" : "primary"}
            onClick={() => void act()}
            // A reason is required to set a line aside, and the button says so
            // by staying off rather than by a dialog after the fact.
            disabled={busy || (mode === "discard" && reason.trim().length < 5)}
          >
            {mode === "discard" ? "Exclude" : "Release"}
          </Button>
        )}
      </DialogActions>
    </Dialog>
  );
}

function Section({
  title,
  children,
}: {
  title: string;
  children: React.ReactNode;
}) {
  return (
    <Box>
      <Typography
        sx={{
          fontSize: 11,
          fontWeight: 700,
          color: "text.secondary",
          textTransform: "uppercase",
          letterSpacing: 0.5,
          mb: 0.75,
        }}
      >
        {title}
      </Typography>
      <Stack spacing={0.5}>{children}</Stack>
    </Box>
  );
}

function Row({
  label,
  value,
  mono = true,
  warn = false,
}: {
  label: string;
  value: string | null | undefined;
  mono?: boolean;
  warn?: boolean;
}) {
  return (
    <Stack direction="row" spacing={2}>
      <Typography sx={{ fontSize: 12.5, color: "text.secondary", width: 110, flexShrink: 0 }}>
        {label}
      </Typography>
      <Typography
        sx={{
          fontSize: 12.5,
          fontFamily: mono ? "monospace" : undefined,
          color: warn ? "warning.main" : "text.primary",
          wordBreak: "break-word",
        }}
      >
        {value || "—"}
      </Typography>
    </Stack>
  );
}
