import { useCallback, useEffect, useState } from "react";
import axios from "axios";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Checkbox from "@mui/material/Checkbox";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import FormControlLabel from "@mui/material/FormControlLabel";
import Grid from "@mui/material/Grid";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import PageHeader from "../../../components/resource/PageHeader";
import { FINGER_CODE } from "../../identity-check/types";
import AnotherFinger, { FINGER_NAMES } from "../../identity-check/AnotherFinger";
import { BridgeError, captureFinger, scannerStatus, type BridgeStatus } from "../../../lib/scannerBridge";
import {
  cancelRequest,
  closeStation,
  completeRequest,
  getStation,
  openStation,
  waitingRequests,
  type RemoteCapture,
  type RemoteRequest,
  type Station,
} from "../api";

/**
 * Remote scanner — the PC end of "Send to PC".
 *
 * A handset whose fingerprint reader will not read sends the fingerprint step
 * here. This computer shows a pairing code; a handset that has typed it can
 * send requests. Each request carries the photograph the handset took, so the
 * officer here can confirm the face before taking the fingers. The fingers go
 * back to the handset, which submits them with the beneficiary at its next
 * sync.
 */

/** Same floor as the handset and the fingerprint desk. */
export const MIN_USABLE_QUALITY = 20;

const POLL_MS = 3_000;

function refusal(error: unknown, fallback: string): string {
  if (error instanceof BridgeError) return error.message;
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;
    const first = errors ? Object.values(errors)[0]?.[0] : undefined;
    return first ?? error.response?.data?.message ?? fallback;
  }
  return fallback;
}

export default function RemoteScannerPage() {
  const [station, setStation] = useState<Station | null>(null);
  const [loading, setLoading] = useState(true);
  const [label, setLabel] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [requests, setRequests] = useState<RemoteRequest[]>([]);
  const [bridge, setBridge] = useState<BridgeStatus | null>(null);

  useEffect(() => {
    getStation()
      .then(setStation)
      .catch((error) => setProblem(refusal(error, "Unable to load the remote scanner.")))
      .finally(() => setLoading(false));
  }, []);

  // Requests arrive while the officer waits; the pairing list grows as phones pair.
  const stationId = station?.id ?? null;

  const refresh = useCallback(async () => {
    if (!stationId) return;
    try {
      const [waiting, latest] = await Promise.all([waitingRequests(stationId), getStation()]);
      setRequests(waiting);
      if (latest) setStation(latest);
    } catch (error) {
      setProblem(refusal(error, "Unable to check for requests."));
    }
  }, [stationId]);

  useEffect(() => {
    if (!stationId) return;
    void refresh();
    const timer = window.setInterval(() => void refresh(), POLL_MS);
    return () => window.clearInterval(timer);
  }, [stationId, refresh]);

  useEffect(() => {
    let alive = true;
    const check = async () => {
      try {
        const status = await scannerStatus();
        if (alive) setBridge(status);
      } catch {
        if (alive) setBridge(null);
      }
    };
    void check();
    const timer = window.setInterval(() => void check(), 10_000);
    return () => {
      alive = false;
      window.clearInterval(timer);
    };
  }, []);

  const scannerReady = bridge?.reader === "READY" || bridge?.reader === "BUSY";

  const start = async () => {
    setBusy(true);
    setProblem(null);
    try {
      setStation(await openStation(label.trim()));
    } catch (error) {
      setProblem(refusal(error, "Unable to start the remote scanner."));
    } finally {
      setBusy(false);
    }
  };

  const stop = async () => {
    if (!station) return;
    setBusy(true);
    try {
      await closeStation(station.id);
      setStation(null);
      setRequests([]);
    } catch (error) {
      setProblem(refusal(error, "Unable to stop the remote scanner."));
    } finally {
      setBusy(false);
    }
  };

  const current = requests[0] ?? null;

  return (
    <Box>
      <PageHeader
        title="Remote scanner"
        subtitle="Take fingerprints on this computer for a paired phone whose scanner cannot read."
        crumbs={[{ label: "Verification" }, { label: "Remote scanner" }]}
      />

      {problem && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setProblem(null)}>
          {problem}
        </Alert>
      )}

      {station && !scannerReady && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          No fingerprint scanner is ready on this computer. Connect the scanner and confirm that the scanner bridge
          is running.
        </Alert>
      )}

      {loading ? (
        <CircularProgress size={24} />
      ) : !station ? (
        <Card variant="outlined" sx={{ maxWidth: 520 }}>
          <CardContent>
            <Typography sx={{ fontWeight: 700, mb: 1 }}>Start the remote scanner</Typography>
            <Typography sx={{ fontSize: 13, color: "text.secondary", mb: 2 }}>
              This computer will show a pairing code. Officers enter the code in the field app once, then use
              &ldquo;Send to PC&rdquo; when their phone cannot read a fingerprint.
            </Typography>
            <TextField
              size="small"
              fullWidth
              label="Name for this computer (optional)"
              placeholder="e.g. Bazale EPA desk"
              value={label}
              onChange={(e) => setLabel(e.target.value)}
              sx={{ mb: 2 }}
            />
            <Button variant="contained" onClick={() => void start()} disabled={busy}>
              Start
            </Button>
          </CardContent>
        </Card>
      ) : (
        <Grid container spacing={2}>
          <Grid item xs={12} md={4}>
            <Card variant="outlined">
              <CardContent>
                <Typography sx={{ fontWeight: 700 }}>{station.label}</Typography>
                <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 1 }}>Pairing code</Typography>
                {station.pair_code ? (
                  <>
                    <Typography
                      data-testid="pair-code"
                      sx={{ fontSize: 40, fontWeight: 800, letterSpacing: 6, fontFamily: "monospace" }}
                    >
                      {station.pair_code}
                    </Typography>
                    <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                      Valid until{" "}
                      {station.pair_code_expires_at
                        ? new Date(station.pair_code_expires_at).toLocaleTimeString()
                        : "—"}
                      . Paired phones stay paired after it expires.
                    </Typography>
                  </>
                ) : (
                  <Typography sx={{ fontSize: 13, my: 1 }}>The code has expired.</Typography>
                )}
                <Stack direction="row" spacing={1} sx={{ mt: 2 }}>
                  <Button size="small" variant="outlined" onClick={() => void start()} disabled={busy}>
                    New code
                  </Button>
                  <Button size="small" color="error" onClick={() => void stop()} disabled={busy}>
                    Stop
                  </Button>
                </Stack>

                <Typography sx={{ fontWeight: 700, mt: 3, mb: 1 }}>Paired phones ({station.paired.length})</Typography>
                {station.paired.length === 0 ? (
                  <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
                    No phones paired yet. In the field app, open Profile, then Pair with a PC, and enter the code.
                  </Typography>
                ) : (
                  station.paired.map((p, i) => (
                    <Typography key={i} sx={{ fontSize: 13 }}>
                      {p.name ?? "Unknown officer"}
                    </Typography>
                  ))
                )}

                {requests.length > 1 && (
                  <Typography sx={{ fontSize: 13, mt: 2 }}>{requests.length - 1} more waiting after this one.</Typography>
                )}
              </CardContent>
            </Card>
          </Grid>

          <Grid item xs={12} md={8}>
            {current ? (
              <RequestPanel
                key={current.id}
                request={current}
                scannerReady={scannerReady}
                onDone={() => void refresh()}
              />
            ) : (
              <Card variant="outlined">
                <CardContent>
                  <Stack direction="row" spacing={1.5} alignItems="center">
                    <CircularProgress size={18} />
                    <Typography sx={{ color: "text.secondary" }}>
                      Waiting for a request. A request appears here a few seconds after a paired phone sends it.
                    </Typography>
                  </Stack>
                </CardContent>
              </Card>
            )}
          </Grid>
        </Grid>
      )}
    </Box>
  );
}

function RequestPanel({
  request,
  scannerReady,
  onDone,
}: {
  request: RemoteRequest;
  scannerReady: boolean;
  onDone: () => void;
}) {
  const [faceMatches, setFaceMatches] = useState(false);
  const [captures, setCaptures] = useState<Record<string, RemoteCapture>>({});
  const [scanning, setScanning] = useState<string | null>(null);
  const [sending, setSending] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error" | "warning"; text: string } | null>(null);
  // Fingers beyond the ones the phone asked for. They go back with the rest.
  const [extra, setExtra] = useState<string[]>([]);
  const shown = [...request.fingers, ...extra];

  const allTaken = request.fingers.every((f) => captures[f]);

  const take = async (finger: string) => {
    setScanning(finger);
    setMessage(null);
    try {
      const reading = await captureFinger(FINGER_CODE[finger] ?? 0);
      if (reading.quality < MIN_USABLE_QUALITY) {
        setMessage({
          tone: "warning",
          text: `The reading was too faint (quality ${reading.quality}). Lift the finger, clean the finger and the glass, then press flat and firm.`,
        });
        return;
      }
      setCaptures((prev) => ({
        ...prev,
        [finger]: {
          finger,
          template: reading.template,
          template_format: reading.format,
          quality: reading.quality,
          device_model: reading.deviceModel,
          device_serial: reading.deviceSerial,
        },
      }));
    } catch (error) {
      setMessage({ tone: "error", text: refusal(error, "The fingerprint was not captured.") });
    } finally {
      setScanning(null);
    }
  };

  const send = async () => {
    setSending(true);
    setMessage(null);
    try {
      await completeRequest(request.id, Object.values(captures), faceMatches);
      setMessage({ tone: "success", text: "Fingerprints sent to the phone." });
      onDone();
    } catch (error) {
      setMessage({ tone: "error", text: refusal(error, "The fingerprints were not sent.") });
    } finally {
      setSending(false);
    }
  };

  const cancel = async () => {
    try {
      await cancelRequest(request.id);
    } finally {
      onDone();
    }
  };

  return (
    <Card variant="outlined">
      <CardContent>
        <Stack direction={{ xs: "column", sm: "row" }} spacing={3}>
          <Box sx={{ flexShrink: 0 }}>
          <Box
            sx={{
              width: 200,
              height: 266,
              borderRadius: 1,
              border: 1,
              borderColor: "divider",
              overflow: "hidden",
              bgcolor: "action.hover",
              flexShrink: 0,
            }}
          >
            {request.photo ? (
              <Box
                component="img"
                alt={request.photo_source === "ON_FILE" ? "Photograph on file" : "Photograph taken by the phone"}
                src={`data:image/jpeg;base64,${request.photo}`}
                sx={{ width: "100%", height: "100%", objectFit: "cover" }}
              />
            ) : (
              <Typography sx={{ p: 2, fontSize: 13 }}>
                No photograph was sent, and none is on file. Cancel this request and use the fingerprint desk.
              </Typography>
            )}
          </Box>
          {request.photo_source === "ON_FILE" && (
            <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.5, maxWidth: 200 }}>
              Photo on file. The phone sent none, because this is a fingerprint recapture.
            </Typography>
          )}
          </Box>

          <Box sx={{ flex: 1 }}>
            <Typography sx={{ fontSize: 22, fontWeight: 800 }}>{request.full_name}</Typography>
            <Typography sx={{ color: "text.secondary", mb: 2 }}>
              National ID {request.national_id} · sent by {request.requested_by ?? "a paired phone"}
            </Typography>

            <Typography sx={{ fontWeight: 700, mb: 0.5 }}>1. Identity confirmation</Typography>
            <FormControlLabel
              control={
                <Checkbox
                  checked={faceMatches}
                  disabled={!request.photo}
                  onChange={(e) => setFaceMatches(e.target.checked)}
                />
              }
              label="The person at this computer is the person in this photograph."
            />

            <Typography sx={{ fontWeight: 700, mt: 2, mb: 1 }}>2. Fingerprints</Typography>
            <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
              {shown.map((finger) =>
                captures[finger] ? (
                  <Chip
                    key={finger}
                    color="success"
                    icon={<CheckCircleIcon />}
                    label={`${FINGER_NAMES[finger] ?? finger} · ${captures[finger].quality}`}
                    onDelete={() =>
                      setCaptures((prev) => {
                        const next = { ...prev };
                        delete next[finger];
                        return next;
                      })
                    }
                  />
                ) : (
                  <Button
                    key={finger}
                    variant="outlined"
                    startIcon={scanning === finger ? <CircularProgress size={16} /> : <FingerprintIcon />}
                    disabled={!faceMatches || !scannerReady || scanning !== null || sending}
                    onClick={() => void take(finger)}
                  >
                    {FINGER_NAMES[finger] ?? finger}
                  </Button>
                ),
              )}
              <AnotherFinger
                exclude={shown}
                disabled={!faceMatches || !scannerReady || scanning !== null || sending}
                onPick={(finger) => {
                  setExtra((prev) => [...prev, finger]);
                  void take(finger);
                }}
              />
            </Stack>

            {message && (
              <Alert severity={message.tone} sx={{ mt: 2 }}>
                {message.text}
              </Alert>
            )}

            <Stack direction="row" spacing={1} sx={{ mt: 3 }}>
              <Button variant="contained" disabled={!allTaken || !faceMatches || sending} onClick={() => void send()}>
                Send to phone
              </Button>
              <Button color="inherit" disabled={sending} onClick={() => void cancel()}>
                Cancel request
              </Button>
            </Stack>
          </Box>
        </Stack>
      </CardContent>
    </Card>
  );
}
