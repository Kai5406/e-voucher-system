import { useCallback, useEffect, useMemo, useState } from "react";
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
import List from "@mui/material/List";
import ListItemButton from "@mui/material/ListItemButton";
import ListItemText from "@mui/material/ListItemText";
import Stack from "@mui/material/Stack";
import Switch from "@mui/material/Switch";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import PageHeader from "../../../components/resource/PageHeader";
import FarmerPhoto from "../../farmers/components/FarmerPhoto";
import type { FarmerRecord } from "../../farmers/types";
import { FINGER_CODE } from "../../identity-check/types";
import AnotherFinger, { FINGER_NAMES } from "../../identity-check/AnotherFinger";
import { BridgeError, captureFinger, scannerStatus, type BridgeStatus } from "../../../lib/scannerBridge";
import { deskQueue, fingersOnFile, saveDeskFinger, type FingersOnFile, type IdentityCheck } from "../api";
import { LAYOUT_GAP, TOPBAR_HEIGHT } from "../../../layouts/constants";

/**
 * The fingerprint desk.
 *
 * The phone verifies a beneficiary against PMU's list and takes their photo.
 * Where the phone's scanner will not read, the person walks to this PC and
 * their fingers are taken here, on a reader that does.
 *
 * ## The one rule
 *
 * The desk officer did not see this person at the phone. So before a finger
 * is taken they must say how they know it is the same person: the face
 * matches the photo the phone took, or the National ID on the card in the
 * person's hand is the one on file. The server refuses a desk finger without
 * one, and holds each to what it claims.
 *
 * A capture under quality 20 is not saved. On the field handsets every frame
 * that low gave a template too small to ever match; storing one would enrol
 * somebody who can then never be verified.
 */

/** Same floor as the handset: below it the frame is dim, not a finger. */
export const MIN_USABLE_QUALITY = 20;

const QUEUE_REFRESH_MS = 15_000;

function today(): string {
  const now = new Date();
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

function refusal(error: unknown, fallback: string): string {
  if (error instanceof BridgeError) return error.message;
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;
    const first = errors ? Object.values(errors)[0]?.[0] : undefined;
    return first ?? error.response?.data?.message ?? fallback;
  }
  return fallback;
}

export default function FingerprintDeskPage() {
  const [todayOnly, setTodayOnly] = useState(true);
  const [search, setSearch] = useState("");
  const [queue, setQueue] = useState<FarmerRecord[]>([]);
  const [queueTotal, setQueueTotal] = useState(0);
  const [queueLoading, setQueueLoading] = useState(true);
  const [queueError, setQueueError] = useState<string | null>(null);

  const [bridge, setBridge] = useState<BridgeStatus | null>(null);
  const [selected, setSelected] = useState<FarmerRecord | null>(null);

  const loadQueue = useCallback(async () => {
    try {
      const page = await deskQueue({ search: search.trim(), since: todayOnly ? today() : undefined });
      setQueue(page.data);
      setQueueTotal(page.meta.total);
      setQueueError(null);
    } catch (error) {
      setQueueError(refusal(error, "Unable to load the queue."));
    } finally {
      setQueueLoading(false);
    }
  }, [search, todayOnly]);

  // The queue fills while the desk works: the phones keep sending people.
  useEffect(() => {
    void loadQueue();
    const timer = window.setInterval(() => void loadQueue(), QUEUE_REFRESH_MS);
    return () => window.clearInterval(timer);
  }, [loadQueue]);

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

  return (
    <Box>
      <PageHeader
        title="Fingerprint desk"
        subtitle="Beneficiaries verified on a handset without fingerprints. Confirm identity, then capture fingerprints on this computer."
        crumbs={[{ label: "Verification" }, { label: "Fingerprint desk" }]}
      />

      {!scannerReady && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          No fingerprint scanner is ready on this computer. Connect the scanner and confirm that the scanner bridge is
          running (its icon appears next to the clock).
        </Alert>
      )}

      <Grid container spacing={2}>
        <Grid item xs={12} md={4}>
          <Card variant="outlined">
            <CardContent>
              <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 1 }}>
                <Typography sx={{ fontWeight: 700 }}>Waiting ({queueTotal})</Typography>
                <FormControlLabel
                  control={<Switch size="small" checked={todayOnly} onChange={(e) => setTodayOnly(e.target.checked)} />}
                  label={<Typography sx={{ fontSize: 13 }}>Today only</Typography>}
                />
              </Stack>
              <TextField
                size="small"
                fullWidth
                label="Search name or National ID"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                sx={{ mb: 1 }}
              />
              {queueError && <Alert severity="error">{queueError}</Alert>}
              {queueLoading ? (
                <Box sx={{ py: 3, textAlign: "center" }}>
                  <CircularProgress size={22} />
                </Box>
              ) : queue.length === 0 ? (
                <Typography sx={{ fontSize: 13, color: "text.secondary", py: 2 }}>
                  No beneficiaries are waiting. Beneficiaries appear here a few seconds after a handset submits them.
                </Typography>
              ) : (
                <List dense disablePadding>
                  {queue.map((farmer) => (
                    <ListItemButton
                      key={farmer.id}
                      selected={selected?.id === farmer.id}
                      onClick={() => setSelected(farmer)}
                    >
                      <ListItemText
                        primary={farmer.full_name}
                        secondary={`${farmer.national_id} · ${farmer.group?.name ?? "No FO"} · ${farmer.fingerprint_count ?? 0} finger(s)`}
                      />
                    </ListItemButton>
                  ))}
                </List>
              )}
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={8}>
          {/* Sticky beside a long queue, so the person picked lower down is
              still on screen. Scrolls on its own if taller than the window. */}
          <Box
            sx={{
              position: { md: "sticky" },
              top: { md: TOPBAR_HEIGHT + LAYOUT_GAP },
              maxHeight: { md: `calc(100vh - ${TOPBAR_HEIGHT + LAYOUT_GAP * 2}px)` },
              overflowY: { md: "auto" },
            }}
          >
          {selected ? (
            <DeskPerson
              key={selected.id}
              farmer={selected}
              scannerReady={scannerReady}
              onDone={() => {
                setSelected(null);
                void loadQueue();
              }}
            />
          ) : (
            <Card variant="outlined">
              <CardContent>
                <Typography sx={{ color: "text.secondary" }}>Select the beneficiary present at the desk.</Typography>
              </CardContent>
            </Card>
          )}
          </Box>
        </Grid>
      </Grid>
    </Box>
  );
}

function DeskPerson({
  farmer,
  scannerReady,
  onDone,
}: {
  farmer: FarmerRecord;
  scannerReady: boolean;
  onDone: () => void;
}) {
  const [fingers, setFingers] = useState<FingersOnFile | null>(null);
  const [faceMatches, setFaceMatches] = useState(false);
  const [typedId, setTypedId] = useState("");
  const [scanning, setScanning] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: "success" | "error" | "warning"; text: string } | null>(null);

  useEffect(() => {
    fingersOnFile(farmer.id)
      .then(setFingers)
      .catch((error) => setMessage({ tone: "error", text: refusal(error, "Unable to retrieve the fingerprints on file for this beneficiary.") }));
  }, [farmer.id]);

  // A photo on file means the face is the check. With no photo (somebody
  // typed on the console) the card is: the ID typed from it must be the one
  // on file. Compared here only to help; the server decides.
  const check: IdentityCheck | null = useMemo(() => {
    if (farmer.has_photo) return faceMatches ? { kind: "PHOTO" } : null;
    const typed = typedId.replace(/[\s-]+/g, "").toUpperCase();
    return typed === farmer.national_id ? { kind: "NATIONAL_ID", nationalId: typed } : null;
  }, [farmer.has_photo, farmer.national_id, faceMatches, typedId]);

  const needed = fingers ? Math.max(0, fingers.required - fingers.onFile.length) : 0;
  const complete = fingers !== null && needed === 0;

  const take = async (finger: string) => {
    if (!check) return;
    setScanning(finger);
    setMessage(null);
    try {
      const reading = await captureFinger(FINGER_CODE[finger] ?? 0);
      if (reading.quality < MIN_USABLE_QUALITY) {
        setMessage({
          tone: "warning",
          text: `The capture was too faint (quality ${reading.quality}). Lift the finger, clean the finger and the scanner glass, then press flat and firmly.`,
        });
        return;
      }
      await saveDeskFinger(farmer.id, { finger, ...reading }, check);
      setFingers((prev) =>
        prev
          ? { ...prev, onFile: [...prev.onFile, finger], missing: prev.missing.filter((f) => f !== finger) }
          : prev,
      );
      setMessage({ tone: "success", text: `${FINGER_NAMES[finger] ?? finger} saved (quality ${reading.quality}).` });
    } catch (error) {
      setMessage({ tone: "error", text: refusal(error, "The fingerprint was not saved.") });
    } finally {
      setScanning(null);
    }
  };

  return (
    <Card variant="outlined">
      <CardContent>
        <Stack direction={{ xs: "column", sm: "row" }} spacing={3}>
          <FarmerPhoto farmerId={farmer.id} hasPhoto={farmer.has_photo} capturedAt={farmer.photo_captured_at} width={220} />

          <Box sx={{ flex: 1 }}>
            <Typography sx={{ fontSize: 22, fontWeight: 800 }}>{farmer.full_name}</Typography>
            <Typography sx={{ color: "text.secondary", mb: 2 }}>
              National ID {farmer.national_id} · {farmer.group?.name ?? "No FO"}
            </Typography>

            <Typography sx={{ fontWeight: 700, mb: 0.5 }}>1. Is this the right person?</Typography>
            {farmer.has_photo ? (
              <FormControlLabel
                control={<Checkbox checked={faceMatches} onChange={(e) => setFaceMatches(e.target.checked)} />}
                label="The person at the desk is the person in this photo."
              />
            ) : (
              <Box>
                <Typography sx={{ fontSize: 13, color: "text.secondary", mb: 1 }}>
                  No photo on file. Request the National ID card and enter the number shown on it.
                </Typography>
                <TextField
                  size="small"
                  label="National ID from their card"
                  value={typedId}
                  onChange={(e) => setTypedId(e.target.value)}
                  error={typedId.length >= 8 && check === null}
                  helperText={
                    typedId.length >= 8 && check === null
                      ? "This is not the number on file. Check the card; it may belong to another person."
                      : " "
                  }
                />
              </Box>
            )}

            <Typography sx={{ fontWeight: 700, mt: 2, mb: 1 }}>
              2. Capture {fingers ? `${needed} more finger${needed === 1 ? "" : "s"}` : "fingerprints"}
            </Typography>

            {fingers === null ? (
              <CircularProgress size={20} />
            ) : (
              <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
                {[...new Set([...fingers.onFile, ...fingers.missing])].map((finger) => {
                  const done = fingers.onFile.includes(finger);
                  return done ? (
                    <Chip key={finger} color="success" icon={<CheckCircleIcon />} label={FINGER_NAMES[finger] ?? finger} />
                  ) : (
                    <Button
                      key={finger}
                      variant="outlined"
                      startIcon={scanning === finger ? <CircularProgress size={16} /> : <FingerprintIcon />}
                      disabled={!check || !scannerReady || scanning !== null || complete}
                      onClick={() => void take(finger)}
                    >
                      {FINGER_NAMES[finger] ?? finger}
                    </Button>
                  );
                })}
                {/* Any other finger, also after the three required are on file. */}
                <AnotherFinger
                  exclude={[...fingers.onFile, ...fingers.missing]}
                  disabled={!check || !scannerReady || scanning !== null}
                  onPick={(finger) => void take(finger)}
                />
              </Stack>
            )}

            {message && (
              <Alert severity={message.tone} sx={{ mt: 2 }}>
                {message.text}
              </Alert>
            )}

            {complete && (
              <Alert severity="success" sx={{ mt: 2 }} action={<Button onClick={onDone}>Next person</Button>}>
                All required fingerprints are on file. The beneficiary may leave the desk.
              </Alert>
            )}
          </Box>
        </Stack>
      </CardContent>
    </Card>
  );
}
