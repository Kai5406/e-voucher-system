import { useEffect, useState } from "react";
import axios from "axios";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Chip from "@mui/material/Chip";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import LinkIcon from "@mui/icons-material/esm/Link";
import { getFarmerPhoto } from "../../farmers/api";
import { confirmMatch, markNotOnList, type QueueCandidate, type QueueFarmer } from "../api";

/**
 * The pieces of a match decision, shared by the queue and by one farmer's
 * own page: the person as verified, a candidate line, and the dialog that
 * records the decision with a note.
 */

export type Decision =
  | { kind: "confirm"; farmer: QueueFarmer; candidate: QueueCandidate }
  | { kind: "not-on-list"; farmer: QueueFarmer };

export function refusal(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
    return first ?? data?.message ?? fallback;
  }
  return fallback;
}

export function FarmerSide({ farmer, canSeePhoto }: { farmer: QueueFarmer; canSeePhoto: boolean }) {
  const [photo, setPhoto] = useState<string | null>(null);

  useEffect(() => {
    if (!canSeePhoto || !farmer.has_photo) return;
    let url: string | null = null;
    let live = true;
    getFarmerPhoto(farmer.id)
      .then((blob) => {
        if (!live) return;
        url = URL.createObjectURL(blob);
        setPhoto(url);
      })
      .catch(() => undefined);
    return () => {
      live = false;
      if (url) URL.revokeObjectURL(url);
    };
  }, [farmer.id, farmer.has_photo, canSeePhoto]);

  return (
    <Stack direction="row" spacing={2} sx={{ width: { md: 320 }, flexShrink: 0 }}>
      <Box
        sx={{
          width: 96,
          height: 128,
          borderRadius: 1.5,
          overflow: "hidden",
          bgcolor: "action.hover",
          border: 1,
          borderColor: "divider",
          flexShrink: 0,
          display: "grid",
          placeItems: "center",
        }}
      >
        {photo ? (
          <Box component="img" src={photo} alt={`Photograph of ${farmer.full_name}`} sx={{ width: "100%", height: "100%", objectFit: "cover" }} />
        ) : (
          <Typography sx={{ fontSize: 11, color: "text.disabled", textAlign: "center", px: 1 }}>
            {farmer.has_photo ? "Photo hidden" : "No photo"}
          </Typography>
        )}
      </Box>
      <Box sx={{ minWidth: 0 }}>
        <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
          Verified in the field
        </Typography>
        <Typography sx={{ fontSize: 17, fontWeight: 800, lineHeight: 1.25, mt: 0.5 }}>{farmer.full_name}</Typography>
        <Typography sx={{ fontFamily: "monospace", fontSize: 14, mt: 0.5 }}>{farmer.national_id ?? "No ID"}</Typography>
        <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 0.5 }}>
          {[farmer.group?.name, farmer.gender === "F" ? "Female" : farmer.gender === "M" ? "Male" : null, farmer.age ? `${farmer.age} yrs` : null]
            .filter(Boolean)
            .join(" · ")}
        </Typography>
      </Box>
    </Stack>
  );
}

/** The list's ID with each character that differs from the card's marked. */
export function MarkedId({ card, list }: { card: string | null; list: string | null }) {
  if (!list) return <Box component="span" sx={{ color: "text.disabled" }}>No ID on the list</Box>;
  const comparable = card !== null && card.length === list.length;
  return (
    <Box component="span" sx={{ fontFamily: "monospace", fontSize: 14 }}>
      {list.split("").map((ch, i) => {
        const differs = comparable && card![i]?.toUpperCase() !== ch.toUpperCase();
        return (
          <Box
            key={i}
            component="span"
            sx={differs ? { bgcolor: "rgba(211,47,47,0.14)", color: "error.dark", borderRadius: 0.5, px: 0.25 } : undefined}
          >
            {ch}
          </Box>
        );
      })}
    </Box>
  );
}

export function CandidateRow({
  farmer,
  candidate,
  canDecide,
  onConfirm,
}: {
  farmer: QueueFarmer;
  candidate: QueueCandidate;
  canDecide: boolean;
  onConfirm: () => void;
}) {
  const { entry, score, reasons } = candidate;
  const strength = score >= 100 ? "success" : score >= 60 ? "warning" : "default";

  return (
    <Stack direction={{ xs: "column", sm: "row" }} spacing={2} alignItems={{ sm: "center" }} sx={{ py: 1.25 }}>
      <Chip size="small" color={strength} label={score} sx={{ fontWeight: 800, minWidth: 44 }} />
      <Box sx={{ flex: 1, minWidth: 0 }}>
        <Stack direction="row" spacing={1.5} alignItems="baseline" flexWrap="wrap" useFlexGap>
          <Typography sx={{ fontWeight: 700 }}>{entry.name ?? "No name"}</Typography>
          <MarkedId card={farmer.national_id} list={entry.national_id} />
        </Stack>
        <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
          {[entry.fo_name, entry.section_name ? `Section ${entry.section_name}` : null, entry.serial ? `Serial ${entry.serial}` : null, entry.gender]
            .filter(Boolean)
            .join(" · ")}
        </Typography>
        <Stack direction="row" spacing={0.5} flexWrap="wrap" useFlexGap sx={{ mt: 0.5 }}>
          {reasons.map((reason) => (
            <Chip key={reason} size="small" variant="outlined" label={reason} sx={{ fontSize: 11, height: 22 }} />
          ))}
        </Stack>
      </Box>
      {canDecide && (
        <Button variant="contained" size="small" startIcon={<LinkIcon />} onClick={onConfirm} sx={{ flexShrink: 0 }}>
          This is them
        </Button>
      )}
    </Stack>
  );
}

export function DecisionDialog({
  decision,
  onCancel,
  onDone,
}: {
  decision: Decision;
  onCancel: () => void;
  onDone: (text: string, undo?: string) => void;
}) {
  const confirming = decision.kind === "confirm";
  const [note, setNote] = useState(
    confirming
      ? `Matched at the office: ${decision.candidate.reasons.join("; ").toLowerCase()}.`
      : "Searched by name and National ID across the district; no line on the list fits.",
  );
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      if (decision.kind === "confirm") {
        await confirmMatch(decision.farmer.id, decision.candidate.entry.id, note);
        onDone(`${decision.farmer.full_name} is now matched to ${decision.candidate.entry.label}.`);
      } else {
        await markNotOnList(decision.farmer.id, note);
        onDone(`${decision.farmer.full_name} is marked as not on the list.`, decision.farmer.id);
      }
    } catch (e) {
      setError(refusal(e, "Not saved."));
      setBusy(false);
    }
  };

  return (
    <Dialog open onClose={busy ? undefined : onCancel} maxWidth="sm" fullWidth>
      <DialogTitle>{confirming ? "Confirm this match" : "Not on the PMU list"}</DialogTitle>
      <DialogContent>
        <Typography sx={{ mb: 2, color: "text.secondary" }}>
          {confirming
            ? `${decision.farmer.full_name} (${decision.farmer.national_id ?? "no ID"}) will be matched to ${decision.candidate.entry.name ?? "this line"} (${decision.candidate.entry.national_id ?? "no ID on the list"}). The list line keeps what PMU typed; the ID from the card stays on the beneficiary.`
            : `${decision.farmer.full_name} leaves the queue. SAPP decides about people who are not on the list.`}
        </Typography>
        <TextField
          label="Reason"
          fullWidth
          multiline
          minRows={2}
          value={note}
          onChange={(e) => setNote(e.target.value)}
          helperText="Recorded with your name."
        />
        {error && (
          <Alert severity="error" sx={{ mt: 2 }}>
            {error}
          </Alert>
        )}
      </DialogContent>
      <DialogActions>
        <Button onClick={onCancel} disabled={busy}>
          Cancel
        </Button>
        <Button variant="contained" onClick={() => void save()} disabled={busy || note.trim() === ""}>
          {confirming ? "Confirm match" : "Mark not on the list"}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
