import { useCallback, useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import CircularProgress from "@mui/material/CircularProgress";
import Divider from "@mui/material/Divider";
import Stack from "@mui/material/Stack";
import Typography from "@mui/material/Typography";
import PersonOffOutlinedIcon from "@mui/icons-material/esm/PersonOffOutlined";
import OpenInNewIcon from "@mui/icons-material/esm/OpenInNew";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { farmerCase, reopenMatch, type FarmerCase } from "../api";
import { CandidateRow, DecisionDialog, FarmerSide, refusal, type Decision } from "../components/MatchParts";

/**
 * One farmer against PMU's list: the matching queue, for this person only.
 *
 * Opened from the farmers list. It shows where the person stands — on the
 * list, still to check, or found not on it — and, unless they are already
 * matched, the lines that might be theirs. A "not on the list" decision can
 * be looked at again here, with the note that was given.
 */
export default function FarmerMatchPage() {
  const { farmerId = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canDecide = can("roster.match");
  const canSeePhoto = can("farmers.view_photo");

  const [data, setData] = useState<FarmerCase | null>(null);
  const [loading, setLoading] = useState(true);
  const [decision, setDecision] = useState<Decision | null>(null);
  const [notice, setNotice] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setData(await farmerCase(farmerId));
    } catch (error) {
      setNotice({ tone: "error", text: refusal(error, "Unable to load this farmer.") });
    } finally {
      setLoading(false);
    }
  }, [farmerId]);

  useEffect(() => {
    void load();
  }, [load]);

  const decided = (text: string) => {
    setDecision(null);
    setNotice({ tone: "success", text });
    void load();
  };

  const reopen = async () => {
    try {
      await reopenMatch(farmerId);
      setNotice({ tone: "success", text: "Back in the matching queue." });
      void load();
    } catch (error) {
      setNotice({ tone: "error", text: refusal(error, "Unable to reopen.") });
    }
  };

  return (
    <Box>
      <PageHeader
        title={data ? `PMU list: ${data.farmer.full_name}` : "PMU list"}
        subtitle="Find this person's line on the PMU list, or record that they are not on it."
        actions={
          <Stack direction="row" spacing={1}>
            <Button size="small" variant="outlined" onClick={() => navigate(`/farmers/${farmerId}`)}>
              Open farmer
            </Button>
            <Button size="small" variant="outlined" onClick={() => navigate("/matching")}>
              Matching queue
            </Button>
          </Stack>
        }
      />

      {notice && (
        <Alert severity={notice.tone} sx={{ mb: 2 }} onClose={() => setNotice(null)}>
          {notice.text}
        </Alert>
      )}

      {loading && !data ? (
        <Box sx={{ display: "grid", placeItems: "center", py: 8 }}>
          <CircularProgress />
        </Box>
      ) : data ? (
        <Stack spacing={2} sx={{ opacity: loading ? 0.6 : 1 }}>
          {data.status === "ON_LIST" && data.entry && (
            <Alert
              severity="success"
              action={
                <Button color="inherit" size="small" endIcon={<OpenInNewIcon />} onClick={() => navigate(`/roster?entry=${data.entry!.id}`)}>
                  Open the line
                </Button>
              }
            >
              On the PMU list as {data.entry.label}
              {data.entry.match_method_label ? ` (${data.entry.match_method_label.toLowerCase()})` : ""}.
            </Alert>
          )}

          {data.status === "NOT_ON_LIST" && data.checked && (
            <Alert
              severity="info"
              action={
                canDecide ? (
                  <Button color="inherit" size="small" onClick={() => void reopen()}>
                    Put back in the queue
                  </Button>
                ) : undefined
              }
            >
              Marked not on the list
              {data.checked.by ? ` by ${data.checked.by}` : ""} on {new Date(data.checked.at).toLocaleDateString()}.
              {data.checked.note ? ` Reason: ${data.checked.note}` : ""}
            </Alert>
          )}

          <Card variant="outlined">
            <CardContent>
              <Stack direction={{ xs: "column", md: "row" }} spacing={3}>
                <FarmerSide farmer={data.farmer} canSeePhoto={canSeePhoto} />

                {data.status !== "ON_LIST" && (
                  <Box sx={{ flex: 1, minWidth: 0 }}>
                    <Typography
                      sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary", mb: 1 }}
                    >
                      Possible lines on the PMU list
                    </Typography>

                    {data.candidates.length === 0 ? (
                      <Typography sx={{ color: "text.secondary", fontSize: 14, py: 1 }}>
                        No likely line found in this district.
                      </Typography>
                    ) : (
                      <Stack divider={<Divider flexItem />}>
                        {data.candidates.map((candidate) => (
                          <CandidateRow
                            key={candidate.entry.id}
                            farmer={data.farmer}
                            candidate={candidate}
                            canDecide={canDecide}
                            onConfirm={() => setDecision({ kind: "confirm", farmer: data.farmer, candidate })}
                          />
                        ))}
                      </Stack>
                    )}

                    {canDecide && data.status === "TO_CHECK" && (
                      <Box sx={{ mt: 2 }}>
                        <Button
                          variant="outlined"
                          color="inherit"
                          size="small"
                          startIcon={<PersonOffOutlinedIcon />}
                          onClick={() => setDecision({ kind: "not-on-list", farmer: data.farmer })}
                        >
                          Not on the list
                        </Button>
                      </Box>
                    )}
                  </Box>
                )}
              </Stack>
            </CardContent>
          </Card>
        </Stack>
      ) : null}

      {decision && <DecisionDialog decision={decision} onCancel={() => setDecision(null)} onDone={decided} />}
    </Box>
  );
}
