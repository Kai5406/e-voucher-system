import { useCallback, useEffect, useState } from "react";
import axios from "axios";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import Divider from "@mui/material/Divider";
import InputAdornment from "@mui/material/InputAdornment";
import Pagination from "@mui/material/Pagination";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import SearchIcon from "@mui/icons-material/esm/Search";
import PersonOffOutlinedIcon from "@mui/icons-material/esm/PersonOffOutlined";
import LinkIcon from "@mui/icons-material/esm/Link";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { getFarmerPhoto } from "../../farmers/api";
import {
  confirmMatch,
  markNotOnList,
  matchingQueue,
  reopenMatch,
  type QueueCandidate,
  type QueueFarmer,
  type QueuePage,
} from "../api";

/**
 * Matching.
 *
 * People verified in the field whose card did not meet their line on PMU's
 * list: the list had no ID for them, a mistyped one, or put them in another
 * FO. The server suggests lines from the whole district, allowing for
 * look-alike characters, typing slips and spelling. Nothing binds itself: an
 * officer confirms each match with a note, or marks the person not on the
 * list. Both are recorded with their name.
 */

type Decision =
  | { kind: "confirm"; farmer: QueueFarmer; candidate: QueueCandidate }
  | { kind: "not-on-list"; farmer: QueueFarmer };

function refusal(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
    return first ?? data?.message ?? fallback;
  }
  return fallback;
}

export default function RosterMatchingPage() {
  const { can } = useAuth();
  const canDecide = can("roster.match");
  const canSeePhoto = can("farmers.view_photo");

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const [result, setResult] = useState<QueuePage | null>(null);
  const [loading, setLoading] = useState(true);
  const [decision, setDecision] = useState<Decision | null>(null);
  const [notice, setNotice] = useState<{ tone: "success" | "error"; text: string; undo?: string } | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setResult(await matchingQueue({ page, search: query || undefined }));
    } catch (error) {
      setNotice({ tone: "error", text: refusal(error, "Unable to load the matching queue.") });
    } finally {
      setLoading(false);
    }
  }, [page, query]);

  useEffect(() => {
    void load();
  }, [load]);

  // Search as the officer stops typing, not on every key.
  useEffect(() => {
    const timer = setTimeout(() => {
      setPage(1);
      setQuery(search.trim());
    }, 350);
    return () => clearTimeout(timer);
  }, [search]);

  const decided = (text: string, undo?: string) => {
    setDecision(null);
    setNotice({ tone: "success", text, undo });
    void load();
  };

  const undo = async (farmerId: string) => {
    try {
      await reopenMatch(farmerId);
      setNotice({ tone: "success", text: "Back in the queue." });
      void load();
    } catch (error) {
      setNotice({ tone: "error", text: refusal(error, "Unable to undo.") });
    }
  };

  return (
    <Box>
      <PageHeader
        title="Matching"
        subtitle="People verified in the field who were not found on the PMU list. Confirm their line on the list, or mark them as not on it."
      />

      <Stack direction={{ xs: "column", sm: "row" }} spacing={2} alignItems={{ sm: "center" }} sx={{ mb: 2 }}>
        <TextField
          size="small"
          placeholder="Search by name or National ID"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          sx={{ width: { xs: "100%", sm: 340 } }}
          InputProps={{
            startAdornment: (
              <InputAdornment position="start">
                <SearchIcon fontSize="small" />
              </InputAdornment>
            ),
          }}
        />
        <Box sx={{ flex: 1 }} />
        {result && (
          <Stack direction="row" spacing={1}>
            <Chip color="warning" variant="outlined" label={`${result.meta.total} to match`} />
            <Chip variant="outlined" label={`${result.meta.checked} not on the list`} />
          </Stack>
        )}
      </Stack>

      {notice && (
        <Alert
          severity={notice.tone}
          sx={{ mb: 2 }}
          onClose={() => setNotice(null)}
          action={
            notice.undo ? (
              <Button color="inherit" size="small" onClick={() => void undo(notice.undo!)}>
                Undo
              </Button>
            ) : undefined
          }
        >
          {notice.text}
        </Alert>
      )}

      {loading && !result ? (
        <Box sx={{ display: "grid", placeItems: "center", py: 8 }}>
          <CircularProgress />
        </Box>
      ) : result && result.data.length === 0 ? (
        <Card variant="outlined">
          <CardContent sx={{ textAlign: "center", py: 6 }}>
            <Typography sx={{ fontWeight: 700, mb: 0.5 }}>Nothing to match</Typography>
            <Typography sx={{ color: "text.secondary" }}>
              Every verified person is either on the PMU list or marked as not on it.
            </Typography>
          </CardContent>
        </Card>
      ) : (
        <Stack spacing={2} sx={{ opacity: loading ? 0.6 : 1 }}>
          {result?.data.map(({ farmer, candidates }) => (
            <Card key={farmer.id} variant="outlined">
              <CardContent>
                <Stack direction={{ xs: "column", md: "row" }} spacing={3}>
                  <FarmerSide farmer={farmer} canSeePhoto={canSeePhoto} />

                  <Box sx={{ flex: 1, minWidth: 0 }}>
                    <Typography
                      sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary", mb: 1 }}
                    >
                      Possible lines on the PMU list
                    </Typography>

                    {candidates.length === 0 ? (
                      <Typography sx={{ color: "text.secondary", fontSize: 14, py: 1 }}>
                        No likely line found in this district.
                      </Typography>
                    ) : (
                      <Stack divider={<Divider flexItem />}>
                        {candidates.map((candidate) => (
                          <CandidateRow
                            key={candidate.entry.id}
                            farmer={farmer}
                            candidate={candidate}
                            canDecide={canDecide}
                            onConfirm={() => setDecision({ kind: "confirm", farmer, candidate })}
                          />
                        ))}
                      </Stack>
                    )}

                    {canDecide && (
                      <Box sx={{ mt: 2 }}>
                        <Button
                          variant="outlined"
                          color="inherit"
                          size="small"
                          startIcon={<PersonOffOutlinedIcon />}
                          onClick={() => setDecision({ kind: "not-on-list", farmer })}
                        >
                          Not on the list
                        </Button>
                      </Box>
                    )}
                  </Box>
                </Stack>
              </CardContent>
            </Card>
          ))}
        </Stack>
      )}

      {result && result.meta.last_page > 1 && (
        <Box sx={{ display: "flex", justifyContent: "center", mt: 3 }}>
          <Pagination count={result.meta.last_page} page={page} onChange={(_e, value) => setPage(value)} />
        </Box>
      )}

      {decision && <DecisionDialog decision={decision} onCancel={() => setDecision(null)} onDone={decided} />}
    </Box>
  );
}

function FarmerSide({ farmer, canSeePhoto }: { farmer: QueueFarmer; canSeePhoto: boolean }) {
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
function MarkedId({ card, list }: { card: string | null; list: string | null }) {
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

function CandidateRow({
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

function DecisionDialog({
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
