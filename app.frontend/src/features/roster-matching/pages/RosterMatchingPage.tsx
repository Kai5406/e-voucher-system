import { useCallback, useEffect, useState } from "react";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import Divider from "@mui/material/Divider";
import InputAdornment from "@mui/material/InputAdornment";
import Pagination from "@mui/material/Pagination";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import SearchIcon from "@mui/icons-material/esm/Search";
import PersonOffOutlinedIcon from "@mui/icons-material/esm/PersonOffOutlined";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { matchingQueue, reopenMatch, type QueuePage } from "../api";
import { CandidateRow, DecisionDialog, FarmerSide, refusal, type Decision } from "../components/MatchParts";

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
