import { useCallback, useEffect, useRef, useState } from "react";
import Alert from "@mui/material/Alert";
import AlertTitle from "@mui/material/AlertTitle";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import Divider from "@mui/material/Divider";
import Grid from "@mui/material/Grid";
import MenuItem from "@mui/material/MenuItem";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import SearchIcon from "@mui/icons-material/esm/Search";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import UsbIcon from "@mui/icons-material/esm/Usb";
import RestartAltIcon from "@mui/icons-material/esm/RestartAlt";
import PageHeader from "../../../components/resource/PageHeader";
import { lookupByNationalId, lookupErrorMessage } from "../api";
import { FINGER_CODE, type IdentityLookup } from "../types";
import {
  BridgeError,
  forgetBridge,
  scannerStatus,
  verifyFinger,
  type BridgeStatus,
  type MatchResult,
} from "../../../lib/scannerBridge";

/**
 * Prove a beneficiary is who they say they are, on a PC.
 *
 * The same check the dealer handset performs, in a browser: the person states
 * a national ID, the server hands back that one person's stored fingerprint
 * templates, and the scanner attached to this computer decides whether the
 * finger on the pad belongs to them.
 *
 * ## Why an ID is typed first
 *
 * This is a 1:1 comparison against a claimed identity, not a search. Searching
 * the whole database would multiply the chance of a false accept by the number
 * of people in it: a one-in-a-hundred-thousand error rate across sixty
 * thousand beneficiaries stops being rare. So the person claims an identity
 * and the finger either supports the claim or does not.
 *
 * ## What never reaches this page
 *
 * The finger that was just read. The stored templates go down to the local
 * bridge, and what comes back is a verdict and a score. The live reading stays
 * inside that process and is discarded.
 *
 * ## What a match does and does not prove
 *
 * It proves the finger on the pad belongs to the person who enrolled under
 * that ID. It does not prove that enrolment was honest, and it says nothing
 * about entitlement. Those are different checks, elsewhere.
 */
export default function IdentityCheckPage() {
  const [nationalId, setNationalId] = useState("");
  const [finger, setFinger] = useState("");

  const [looking, setLooking] = useState(false);
  const [lookup, setLookup] = useState<IdentityLookup | null>(null);
  const [lookupError, setLookupError] = useState<string | null>(null);

  const [bridge, setBridge] = useState<BridgeStatus | null>(null);
  const [bridgeProblem, setBridgeProblem] = useState<string | null>(null);
  const [checkingBridge, setCheckingBridge] = useState(true);

  const [scanning, setScanning] = useState(false);
  // Read by the polling timer, which must not be rebuilt every time a scan
  // starts or stops.
  const scanningRef = useRef(false);
  const [result, setResult] = useState<MatchResult | null>(null);
  const [scanError, setScanError] = useState<string | null>(null);

  /**
   * Ask the computer whether it has a scanner.
   *
   * On screen from the start, because "no scanner on this PC" is something to
   * learn before typing an ID and fetching somebody's biometric data, not
   * after.
   *
   * `quiet` is for the checks nobody asked for. A background poll that threw
   * the panel back to "Looking…" every few seconds would be worse than not
   * polling at all.
   */
  const refreshBridge = useCallback(async (quiet = false) => {
    if (!quiet) {
      setCheckingBridge(true);
      // Only a deliberate "Check again" forgets the cached port. A background
      // poll that re-probed four ports every time would spend most of its
      // effort rediscovering what it already knew.
      forgetBridge();
    }
    setBridgeProblem(null);
    try {
      setBridge(await scannerStatus());
    } catch (error) {
      setBridge(null);
      setBridgeProblem(error instanceof BridgeError ? error.message : "Unable to reach the scanner software.");
    } finally {
      if (!quiet) setCheckingBridge(false);
    }
  }, []);

  /**
   * Keep looking, so the operator never has to press a button to be told the
   * truth.
   *
   * The first check happens while the page is still loading its bundle and its
   * own data, which is exactly when a probe is slowest — so a single attempt
   * at mount is not enough, and the first version of this screen showed "not
   * found" until somebody pressed Check again.
   *
   * It also means plugging the reader in, or starting the bridge, is noticed
   * on its own. Polling a loopback port costs nothing; a dealer staring at a
   * wrong answer costs a queue.
   */
  useEffect(() => {
    void refreshBridge();

    const tick = () => {
      // Not during a read. The bridge answers status while scanning, but
      // flipping this panel mid-scan would only distract.
      if (!scanningRef.current) void refreshBridge(true);
    };

    // Often while there is nothing to use, rarely once there is: the first
    // case is somebody waiting for it to appear, the second is only watching
    // for it to disappear.
    const interval = window.setInterval(tick, bridge?.reader === "READY" ? 20_000 : 5_000);

    // Coming back to the tab is the moment most likely to follow "let me plug
    // it in", so it is worth a check that does not wait for the next tick.
    window.addEventListener("focus", tick);

    return () => {
      window.clearInterval(interval);
      window.removeEventListener("focus", tick);
    };
  }, [refreshBridge, bridge?.reader]);

  const find = async () => {
    const claimed = nationalId.trim();
    if (claimed.length === 0) return;

    setLooking(true);
    setLookupError(null);
    setLookup(null);
    setResult(null);
    setScanError(null);

    try {
      const found = await lookupByNationalId(claimed, finger || undefined);
      setLookup(found);
      // Pre-select nothing: which finger to present is the beneficiary's to
      // offer, and the scanner can compare against all of them at once.
    } catch (error) {
      setLookupError(lookupErrorMessage(error));
    } finally {
      setLooking(false);
    }
  };

  const scan = async () => {
    if (!lookup) return;

    setScanning(true);
    scanningRef.current = true;
    setScanError(null);
    setResult(null);

    try {
      const candidates = lookup.fingerprints.map((print) => ({
        id: print.finger,
        template: print.template,
      }));

      // 0 means "whatever finger is presented". The scanner compares against
      // every template served for this one person, which is still 1:1 — one
      // claimed identity, a handful of their own fingers.
      setResult(await verifyFinger(candidates, finger ? FINGER_CODE[finger] ?? 0 : 0));
    } catch (error) {
      setScanError(error instanceof BridgeError ? error.message : "The scan failed.");
    } finally {
      setScanning(false);
      scanningRef.current = false;
    }
  };

  const reset = () => {
    setNationalId("");
    setFinger("");
    setLookup(null);
    setLookupError(null);
    setResult(null);
    setScanError(null);
  };

  /**
   * BUSY counts as usable.
   *
   * It means the scanner is reading a finger — somebody else's tab, or this
   * one a moment ago. The machine can still do the job, and the bridge queues
   * the request, so showing "no scanner" for the seconds a read takes would be
   * a warning about nothing. Only states that need a human to act are treated
   * as not ready.
   */
  const scannerReady = bridge?.reader === "READY" || bridge?.reader === "BUSY";

  return (
    <Box>
      <PageHeader
        title="Identity check"
        subtitle="Enter a National ID, then confirm the beneficiary's identity by fingerprint on this computer."
        crumbs={[{ label: "Redemption" }, { label: "Identity check" }]}
        actions={
          <Button
            size="small"
            variant="outlined"
            startIcon={<RestartAltIcon />}
            onClick={reset}
            disabled={looking || scanning}
          >
            Start over
          </Button>
        }
      />

      {/* ------------------------------------------------ the scanner itself */}

      <Card variant="outlined" sx={{ mb: 2 }}>
        <CardContent sx={{ py: 1.75 }}>
          <Stack direction="row" alignItems="center" gap={1.5} flexWrap="wrap">
            <UsbIcon sx={{ fontSize: 18, color: scannerReady ? "success.main" : "text.disabled" }} />
            <Typography sx={{ fontSize: 12.5, fontWeight: 700 }}>Scanner on this computer</Typography>

            {checkingBridge ? (
              <Stack direction="row" alignItems="center" gap={0.75}>
                <CircularProgress size={13} />
                <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>Checking…</Typography>
              </Stack>
            ) : scannerReady ? (
              <>
                <Chip size="small" color="success" label="Ready" sx={{ fontSize: 11, height: 22, fontWeight: 700 }} />
                <Typography sx={{ fontSize: 12, color: "text.secondary", fontFamily: "monospace" }}>
                  {bridge?.deviceSerial ?? "unknown serial"}
                </Typography>
              </>
            ) : (
              <Chip
                size="small"
                color="warning"
                variant="outlined"
                label={bridge ? bridge.reader.replace(/_/g, " ").toLowerCase() : "not found"}
                sx={{ fontSize: 11, height: 22, fontWeight: 700 }}
              />
            )}

            <Box sx={{ flexGrow: 1 }} />
            <Button size="small" onClick={() => void refreshBridge()} disabled={checkingBridge}>
              Check again
            </Button>
          </Stack>

          {!checkingBridge && !scannerReady && (
            <Alert severity="warning" sx={{ fontSize: 12.5, mt: 1.5 }}>
              {bridgeProblem ??
                bridge?.detail ??
                "No fingerprint scanner software is running on this computer. Install the fingerprint bridge, or use a handset."}
            </Alert>
          )}
        </CardContent>
      </Card>

      <Grid container spacing={2}>
        {/* --------------------------------------------- step 1: who do you claim to be */}

        <Grid item xs={12} md={5}>
          <Card variant="outlined">
            <CardContent>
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
                Step 1 — claimed identity
              </Typography>

              <Stack spacing={1.5}>
                <TextField
                  size="small"
                  fullWidth
                  label="National ID"
                  placeholder="e.g. ABC12345"
                  value={nationalId}
                  disabled={looking || scanning}
                  onChange={(e) => setNationalId(e.target.value.toUpperCase())}
                  onKeyDown={(e) => {
                    if (e.key === "Enter") void find();
                  }}
                  inputProps={{ "aria-label": "National ID" }}
                />

                <TextField
                  size="small"
                  select
                  fullWidth
                  label="Finger (optional)"
                  value={finger}
                  disabled={looking || scanning}
                  onChange={(e) => setFinger(e.target.value)}
                  helperText="Leave blank to accept any finger on file."
                >
                  <MenuItem value="">Any finger on file</MenuItem>
                  {Object.keys(FINGER_CODE).map((key) => (
                    <MenuItem key={key} value={key}>
                      {key.replace(/_/g, " ").toLowerCase()}
                    </MenuItem>
                  ))}
                </TextField>

                <Button
                  variant="contained"
                  startIcon={looking ? <CircularProgress size={15} color="inherit" /> : <SearchIcon />}
                  onClick={() => void find()}
                  disabled={looking || scanning || nationalId.trim().length === 0}
                >
                  {looking ? "Searching…" : "Find beneficiary"}
                </Button>
              </Stack>

              {lookupError && (
                <Alert severity="error" sx={{ fontSize: 12.5, mt: 1.5 }}>
                  {lookupError}
                </Alert>
              )}

              <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 1.75 }}>
                Every lookup is recorded against your account, whether or not a beneficiary is found.
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        {/* ---------------------------------------- step 2: prove it with a finger */}

        <Grid item xs={12} md={7}>
          <Card variant="outlined">
            <CardContent>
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
                Step 2 — fingerprint verification
              </Typography>

              {!lookup ? (
                <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
                  Find a beneficiary first. No data is retrieved until a lookup is made.
                </Typography>
              ) : (
                <>
                  <Typography sx={{ fontSize: 17, fontWeight: 700 }}>
                    {lookup.beneficiary.full_name}
                  </Typography>
                  <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 1.5 }}>
                    {[
                      lookup.beneficiary.farmer_code,
                      lookup.beneficiary.village,
                      lookup.beneficiary.group,
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                  </Typography>

                  <Stack direction="row" gap={0.75} flexWrap="wrap" sx={{ mb: 1.75 }}>
                    {lookup.fingerprints.length > 0 ? (
                      lookup.fingerprints.map((print) => (
                        <Chip
                          key={print.finger}
                          size="small"
                          icon={<FingerprintIcon sx={{ fontSize: 14 }} />}
                          label={print.finger_label}
                          sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                        />
                      ))
                    ) : (
                      <Chip
                        size="small"
                        color="warning"
                        variant="outlined"
                        label="No fingerprint on file"
                        sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                      />
                    )}
                  </Stack>

                  {lookup.fingerprints.length === 0 ? (
                    <Alert severity="warning" sx={{ fontSize: 12.5 }}>
                      No fingerprints have been enrolled for this beneficiary, so there is nothing to
                      compare against. Verify identity by another means; this is not evidence against them.
                    </Alert>
                  ) : (
                    <>
                      <Button
                        variant="contained"
                        size="large"
                        fullWidth
                        startIcon={
                          scanning ? (
                            <CircularProgress size={18} color="inherit" />
                          ) : (
                            <FingerprintIcon />
                          )
                        }
                        onClick={() => void scan()}
                        disabled={scanning || !scannerReady}
                      >
                        {scanning ? "Place the finger on the scanner…" : "Scan finger and compare"}
                      </Button>

                      {!scannerReady && (
                        <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 1 }}>
                          The scanner above must be ready first.
                        </Typography>
                      )}
                    </>
                  )}

                  {scanError && (
                    <Alert severity="error" sx={{ fontSize: 12.5, mt: 1.5 }}>
                      {scanError}
                    </Alert>
                  )}

                  {/* --------------------------------------------- the verdict */}

                  {result && (
                    <>
                      <Divider sx={{ my: 2 }} />
                      <Alert
                        severity={result.matched ? "success" : "error"}
                        icon={result.matched ? <CheckCircleIcon /> : <CancelIcon />}
                        sx={{ fontSize: 13 }}
                      >
                        <AlertTitle sx={{ fontWeight: 700 }}>
                          {result.matched
                            ? `Matched — this is ${lookup.beneficiary.full_name}`
                            : "Did not match"}
                        </AlertTitle>

                        {result.matched ? (
                          <>
                            The finger on the pad belongs to the person enrolled under this National
                            ID
                            {result.id ? ` (${result.id.replace(/_/g, " ").toLowerCase()})` : ""}.
                          </>
                        ) : (
                          <>
                            The finger on the pad is not one of the{" "}
                            {result.compared === 1 ? "fingerprint" : `${result.compared} fingerprints`}{" "}
                            on file for this National ID. Poor finger placement gives the same result
                            as a different person; try once more before concluding anything.
                          </>
                        )}

                        <Box sx={{ mt: 1, fontSize: 12, fontFamily: "monospace" }}>
                          score {result.score} · quality {result.quality} · compared{" "}
                          {result.compared}
                          {result.skipped > 0 ? ` · skipped ${result.skipped}` : ""}
                        </Box>
                      </Alert>

                      {result.matched && lookup.verificationTicket && (
                        <Box
                          sx={{
                            mt: 1.5,
                            p: 1.5,
                            borderRadius: 1.5,
                            bgcolor: "action.hover",
                          }}
                        >
                          <Typography
                            sx={{
                              fontSize: 10.5,
                              fontWeight: 700,
                              letterSpacing: 0.5,
                              textTransform: "uppercase",
                              color: "text.secondary",
                            }}
                          >
                            Verification ticket
                          </Typography>
                          <Typography sx={{ fontSize: 12, fontFamily: "monospace", wordBreak: "break-all" }}>
                            {lookup.verificationTicket}
                          </Typography>
                          <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.5 }}>
                            A redemption quotes this ticket as proof that the check took place, and
                            when. It is not required for this trial.
                          </Typography>
                        </Box>
                      )}
                    </>
                  )}
                </>
              )}
            </CardContent>
          </Card>
        </Grid>
      </Grid>

      <Alert severity="info" sx={{ fontSize: 12.5, mt: 2 }}>
        <AlertTitle sx={{ fontWeight: 700, fontSize: 13 }}>What this proves, and what it does not</AlertTitle>
        A match proves the finger belongs to the person enrolled under that National ID. It does not
        prove that the enrolment was valid, and it does not establish entitlement. The fingerprint read
        here never leaves this computer; only the stored templates are transferred, to this computer.
      </Alert>
    </Box>
  );
}
