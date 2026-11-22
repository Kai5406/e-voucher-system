import { useCallback, useEffect, useState } from "react";
import axios from "axios";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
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
import PageHeader from "../../../components/resource/PageHeader";
import type { FarmerRecord } from "../../farmers/types";
import { BridgeError } from "../../../lib/scannerBridge";
import { useAuth } from "../../../context/AuthContext";
import { deskQueue } from "../api";
import { getRecaptureTrail, type RecapturePermit } from "../../farmers/api";
import FingerCapture from "../components/FingerCapture";
import { useScannerBridge } from "../useScannerBridge";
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

  const { can } = useAuth();
  const canRecapture = can("farmers.recapture_biometrics");
  // Somebody who may recapture can bring anybody to the desk, not only the
  // people still short of fingers.
  const [everyone, setEveryone] = useState(false);
  const [selected, setSelected] = useState<FarmerRecord | null>(null);
  // Readings held on screen and not saved. Picking somebody else would drop
  // them, so the officer is asked first.
  const [unsaved, setUnsaved] = useState(false);
  const pick = (farmer: FarmerRecord | null) => {
    if (unsaved && farmer?.id !== selected?.id
      && !window.confirm("Fingers read for this person are not saved yet. Leave without saving?")) {
      return;
    }
    setUnsaved(false);
    setSelected(farmer);
  };
  // A recapture of the fingers the office allowed for the person picked: the
  // desk then redoes the whole set under it, with the trail on the farmer.
  const [permit, setPermit] = useState<RecapturePermit | null>(null);

  useEffect(() => {
    setPermit(null);
    if (!selected) return;
    let alive = true;
    getRecaptureTrail(selected.id)
      .then((trail) => {
        if (alive) setPermit(trail.active?.scope.includes("FINGERPRINTS") ? trail.active : null);
      })
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, [selected]);

  const loadQueue = useCallback(async () => {
    try {
      const page = await deskQueue({
        search: search.trim(),
        since: todayOnly ? today() : undefined,
        everyone: canRecapture && everyone,
      });
      setQueue(page.data);
      setQueueTotal(page.meta.total);
      setQueueError(null);
    } catch (error) {
      setQueueError(refusal(error, "Unable to load the queue."));
    } finally {
      setQueueLoading(false);
    }
  }, [search, todayOnly, everyone, canRecapture]);

  // The queue fills while the desk works: the phones keep sending people.
  useEffect(() => {
    void loadQueue();
    const timer = window.setInterval(() => void loadQueue(), QUEUE_REFRESH_MS);
    return () => window.clearInterval(timer);
  }, [loadQueue]);

  const { scannerReady } = useScannerBridge();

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
                <Typography sx={{ fontWeight: 700 }}>
                  {everyone && canRecapture ? "All beneficiaries" : "Waiting"} ({queueTotal})
                </Typography>
                <FormControlLabel
                  control={<Switch size="small" checked={todayOnly} onChange={(e) => setTodayOnly(e.target.checked)} />}
                  label={<Typography sx={{ fontSize: 13 }}>Today only</Typography>}
                />
              </Stack>
              {canRecapture && (
                <FormControlLabel
                  sx={{ mb: 1 }}
                  control={<Switch size="small" checked={everyone} onChange={(e) => setEveryone(e.target.checked)} />}
                  label={
                    <Typography sx={{ fontSize: 13 }}>Include beneficiaries with fingers on file (to recapture)</Typography>
                  }
                />
              )}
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
                      onClick={() => pick(farmer)}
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
          {selected && permit && (
            <Alert severity="warning" sx={{ mb: 2 }}>
              Recapture of the fingers allowed{permit.granted_by ? ` by ${permit.granted_by}` : ""}: {permit.reason}. Read
              the full set, then Save: it replaces every finger on file. Nothing changes until you save.
            </Alert>
          )}
          {selected ? (
            <FingerCapture
              key={`${selected.id}-${permit?.id ?? "none"}`}
              farmer={selected}
              scannerReady={scannerReady}
              canRecapture={canRecapture}
              recapturePermitId={permit?.id}
              onUnsavedChange={setUnsaved}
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
