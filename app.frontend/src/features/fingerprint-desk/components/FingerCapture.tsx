import { useEffect, useMemo, useState } from "react";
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
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import FarmerPhoto from "../../farmers/components/FarmerPhoto";
import type { FarmerRecord } from "../../farmers/types";
import { FINGER_CODE } from "../../identity-check/types";
import AnotherFinger, { FINGER_NAMES } from "../../identity-check/AnotherFinger";
import { BridgeError, captureFinger } from "../../../lib/scannerBridge";
import { fingersOnFile, saveDeskFinger, type FingersOnFile, type IdentityCheck } from "../api";

/**
 * Taking one beneficiary's fingers on this PC: confirm it is the right
 * person, then capture what is missing. Used by the fingerprint desk and by
 * a farmer's own fingerprint page.
 *
 * A finger already on file is shown as done. Somebody allowed to recapture
 * (a system administrator) can take it again, which replaces it.
 */

/** Same floor as the handset: below it the frame is dim, not a finger. */
export const MIN_USABLE_QUALITY = 20;

function refusal(error: unknown, fallback: string): string {
  if (error instanceof BridgeError) return error.message;
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;
    const first = errors ? Object.values(errors)[0]?.[0] : undefined;
    return first ?? error.response?.data?.message ?? fallback;
  }
  return fallback;
}

export default function FingerCapture({
  farmer,
  scannerReady,
  onDone,
  doneLabel = "Next person",
  canRecapture = false,
  recapturePermitId,
}: {
  farmer: FarmerRecord;
  scannerReady: boolean;
  onDone: () => void;
  doneLabel?: string;
  /** farmers.recapture_biometrics: a finger on file may be taken again. */
  canRecapture?: boolean;
  /**
   * A recapture permit the office granted for this farmer's fingers. The
   * first finger saved under it clears the whole old set on the server.
   */
  recapturePermitId?: string;
}) {
  const [fingers, setFingers] = useState<FingersOnFile | null>(null);
  const [recapture, setRecapture] = useState<string | null>(null);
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
      await saveDeskFinger(farmer.id, { finger, ...reading }, check, recapturePermitId);
      const replaced = fingers?.onFile.includes(finger) ?? false;
      if (recapturePermitId) {
        // The server cleared the old set on the first finger; read it back.
        setFingers(await fingersOnFile(farmer.id));
        setMessage({ tone: "success", text: `${FINGER_NAMES[finger] ?? finger} recaptured (quality ${reading.quality}).` });
        return;
      }
      setFingers((prev) =>
        prev
          ? {
              ...prev,
              onFile: prev.onFile.includes(finger) ? prev.onFile : [...prev.onFile, finger],
              missing: prev.missing.filter((f) => f !== finger),
            }
          : prev,
      );
      setMessage({
        tone: "success",
        text: `${FINGER_NAMES[finger] ?? finger} ${replaced ? "recaptured" : "saved"} (quality ${reading.quality}).`,
      });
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
                    <Chip
                      key={finger}
                      color="success"
                      icon={<CheckCircleIcon />}
                      label={FINGER_NAMES[finger] ?? finger}
                      // Taking it again replaces it; only an administrator may.
                      onClick={
                        (canRecapture || recapturePermitId) && check && scannerReady && scanning === null
                          ? () => setRecapture(finger)
                          : undefined
                      }
                    />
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

            {(canRecapture || recapturePermitId) && fingers !== null && fingers.onFile.length > 0 && (
              <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 1 }}>
                To recapture a finger on file, click it.
              </Typography>
            )}

            {recapture && (
              <Alert
                severity="warning"
                sx={{ mt: 2 }}
                action={
                  <Stack direction="row" spacing={1}>
                    <Button color="inherit" size="small" onClick={() => setRecapture(null)}>
                      Cancel
                    </Button>
                    <Button
                      color="inherit"
                      size="small"
                      variant="outlined"
                      onClick={() => {
                        const finger = recapture;
                        setRecapture(null);
                        void take(finger);
                      }}
                    >
                      Recapture
                    </Button>
                  </Stack>
                }
              >
                Recapture the {FINGER_NAMES[recapture] ?? recapture}? The finger on file will be replaced.
              </Alert>
            )}

            {message && (
              <Alert severity={message.tone} sx={{ mt: 2 }}>
                {message.text}
              </Alert>
            )}

            {complete && (
              <Alert severity="success" sx={{ mt: 2 }} action={<Button onClick={onDone}>{doneLabel}</Button>}>
                All required fingerprints are on file. The beneficiary may leave the desk.
              </Alert>
            )}
          </Box>
        </Stack>
      </CardContent>
    </Card>
  );
}
