import { useCallback, useEffect, useState } from "react";
import axios from "axios";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import CircularProgress from "@mui/material/CircularProgress";
import Grid from "@mui/material/Grid";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import PageHeader from "../../../components/resource/PageHeader";
import { lookupIdentity, lookupErrorMessage } from "../../identity-check/api";
import { FINGER_NAMES } from "../../identity-check/AnotherFinger";
import { BridgeError, scannerStatus, verifyFinger, type BridgeStatus } from "../../../lib/scannerBridge";
import {
  cancelCheck,
  closeCounterStation,
  completeCheck,
  getCounterStation,
  openCounterStation,
  waitingChecks,
  type CounterCheck,
  type Station,
} from "../api";

/**
 * Counter fingerprint desk — the PC end of the dealer's "Send to PC".
 *
 * A redundancy, not a second way of working: the dealer's phone offers
 * "Send to PC" only after its own scanner has failed. This computer shows a
 * pairing code; a paired phone sends the person it needs checked. The finger
 * is read and matched here, against that person's own enrolment, by the
 * scanner bridge. The check's ticket goes back to the phone, which finishes
 * the hand-over. Nothing is handed over from this page.
 */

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

export default function CounterDeskPage() {
  const [station, setStation] = useState<Station | null>(null);
  const [loading, setLoading] = useState(true);
  const [label, setLabel] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [checks, setChecks] = useState<CounterCheck[]>([]);
  const [bridge, setBridge] = useState<BridgeStatus | null>(null);

  useEffect(() => {
    getCounterStation()
      .then(setStation)
      .catch((error) => setProblem(refusal(error, "Unable to load the counter desk.")))
      .finally(() => setLoading(false));
  }, []);

  const stationId = station?.id ?? null;

  const refresh = useCallback(async () => {
    if (!stationId) return;
    try {
      const [waiting, latest] = await Promise.all([waitingChecks(stationId), getCounterStation()]);
      setChecks(waiting);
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
      setStation(await openCounterStation(label.trim()));
    } catch (error) {
      setProblem(refusal(error, "Unable to start the counter desk."));
    } finally {
      setBusy(false);
    }
  };

  const stop = async () => {
    if (!station) return;
    setBusy(true);
    try {
      await closeCounterStation(station.id);
      setStation(null);
      setChecks([]);
    } catch (error) {
      setProblem(refusal(error, "Unable to stop the counter desk."));
    } finally {
      setBusy(false);
    }
  };

  const current = checks[0] ?? null;

  return (
    <Box>
      <PageHeader
        title="Counter fingerprint desk"
        subtitle="Check a fingerprint on this computer for a paired dealer phone whose scanner has failed."
        crumbs={[{ label: "Redemption" }, { label: "Counter fingerprint desk" }]}
      />

      {problem && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setProblem(null)}>
          {problem}
        </Alert>
      )}

      {station && !scannerReady && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          No fingerprint scanner is ready on this computer. Connect the scanner and confirm that the scanner bridge is
          running.
        </Alert>
      )}

      {loading ? (
        <CircularProgress size={24} />
      ) : !station ? (
        <Card variant="outlined" sx={{ maxWidth: 520 }}>
          <CardContent>
            <Typography sx={{ fontWeight: 700, mb: 1 }}>Start the counter desk</Typography>
            <Typography sx={{ fontSize: 13, color: "text.secondary", mb: 2 }}>
              This computer will show a pairing code. A dealer enters the code in the redemption app when the
              phone&rsquo;s scanner fails, then sends the fingerprint check here.
            </Typography>
            <TextField
              size="small"
              fullWidth
              label="Name for this computer (optional)"
              placeholder="e.g. Bazale shop PC"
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
                      {station.pair_code_expires_at ? new Date(station.pair_code_expires_at).toLocaleTimeString() : "—"}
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
                    No phones paired yet. In the redemption app, a failed scan offers &ldquo;Send to PC&rdquo;, which
                    asks for this code.
                  </Typography>
                ) : (
                  station.paired.map((p, i) => (
                    <Typography key={i} sx={{ fontSize: 13 }}>
                      {p.name ?? "Unknown user"}
                    </Typography>
                  ))
                )}

                {checks.length > 1 && (
                  <Typography sx={{ fontSize: 13, mt: 2 }}>{checks.length - 1} more waiting after this one.</Typography>
                )}
              </CardContent>
            </Card>
          </Grid>

          <Grid item xs={12} md={8}>
            {current ? (
              <CheckPanel key={current.id} check={current} scannerReady={scannerReady} onDone={() => void refresh()} />
            ) : (
              <Card variant="outlined">
                <CardContent>
                  <Stack direction="row" spacing={1.5} alignItems="center">
                    <CircularProgress size={18} />
                    <Typography sx={{ color: "text.secondary" }}>
                      Waiting for a check. It appears here a few seconds after a paired phone sends it.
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

function CheckPanel({
  check,
  scannerReady,
  onDone,
}: {
  check: CounterCheck;
  scannerReady: boolean;
  onDone: () => void;
}) {
  const [scanning, setScanning] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error" | "warning"; text: string } | null>(null);

  const scan = async () => {
    setScanning(true);
    setMessage(null);
    try {
      // The ticket is issued to this computer's user; the server passes it
      // to the phone user only along this pairing, and only for this person.
      const served = await lookupIdentity({ farmerId: check.farmer_id });

      if (served.fingerprints.length === 0 || served.verificationTicket === null) {
        setMessage({
          tone: "error",
          text: `${check.full_name} has no fingerprint on file. Cancel, and check them another way on the phone.`,
        });
        return;
      }

      const result = await verifyFinger(
        served.fingerprints.map((print) => ({ id: print.finger, template: print.template })),
        0,
      );

      if (!result.matched || !result.id) {
        setMessage({
          tone: "warning",
          text: `No match (score ${result.score}). A badly placed finger looks the same as the wrong person: lift it, wipe the glass and the finger, press flat and firm, and read again.`,
        });
        return;
      }

      await completeCheck(check.id, {
        ticketId: served.verificationTicket,
        score: result.score,
        finger: result.id,
      });
      setMessage({
        tone: "success",
        text: `Matched (${FINGER_NAMES[result.id] ?? result.id}, score ${result.score}). The result is on its way to the phone.`,
      });
      onDone();
    } catch (error) {
      setMessage({
        tone: "error",
        text: refusal(error, lookupErrorMessage(error)),
      });
    } finally {
      setScanning(false);
    }
  };

  const cancel = async () => {
    try {
      await cancelCheck(check.id);
    } finally {
      onDone();
    }
  };

  return (
    <Card variant="outlined">
      <CardContent>
        <Typography sx={{ fontSize: 22, fontWeight: 800 }}>{check.full_name}</Typography>
        <Typography sx={{ color: "text.secondary", mb: 2 }}>
          {check.national_id_tail ? `National ID ending ${check.national_id_tail}` : "No National ID on file"}
          {check.voucher_code ? ` · voucher ${check.voucher_code}` : ""} · sent by {check.requested_by ?? "a paired phone"}
        </Typography>

        <Typography sx={{ fontSize: 14, mb: 2 }}>
          Ask the person collecting to place an enrolled finger on this computer&rsquo;s scanner. The phone gets the
          result; the hand-over is finished on the phone.
        </Typography>

        {message && (
          <Alert severity={message.tone} sx={{ mb: 2 }}>
            {message.text}
          </Alert>
        )}

        <Stack direction="row" spacing={1}>
          <Button
            variant="contained"
            startIcon={scanning ? <CircularProgress size={16} color="inherit" /> : <FingerprintIcon />}
            disabled={!scannerReady || scanning}
            onClick={() => void scan()}
          >
            {scanning ? "Reading…" : "Read finger"}
          </Button>
          <Button color="inherit" disabled={scanning} onClick={() => void cancel()}>
            Cancel request
          </Button>
        </Stack>
      </CardContent>
    </Card>
  );
}
