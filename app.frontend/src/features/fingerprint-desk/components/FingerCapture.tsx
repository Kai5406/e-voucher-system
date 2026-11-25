import { useEffect, useMemo, useState } from "react";
import axios from "axios";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Checkbox from "@mui/material/Checkbox";
import CircularProgress from "@mui/material/CircularProgress";
import FormControlLabel from "@mui/material/FormControlLabel";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import FiberNewIcon from "@mui/icons-material/esm/FiberNew";
import FarmerPhoto from "../../farmers/components/FarmerPhoto";
import type { FarmerRecord } from "../../farmers/types";
import { FINGER_CODE } from "../../identity-check/types";
import AnotherFinger, { FINGER_NAMES } from "../../identity-check/AnotherFinger";
import { BridgeError, captureFinger } from "../../../lib/scannerBridge";
import { fingersOnFile, saveFingerprintSet, type DeskCapture, type FingersOnFile, type IdentityCheck } from "../api";

/**
 * Taking one beneficiary's fingers on this PC: confirm it is the right
 * person, read the fingers, then Save. Used by the fingerprint desk and by a
 * farmer's own fingerprint page.
 *
 * ## Nothing is saved until Save
 *
 * A read is held on screen, not sent. Any finger can be read again as often
 * as needed; the newest read replaces the one held. Save sends the whole set
 * in one request, and the server stores all of it or none of it.
 *
 * This replaced saving each finger the moment it was read (2026-11-22). Under
 * a recapture permit the first saved finger wiped the old set, so one bad
 * read after it left the person with half a set, and the only way back was to
 * delete the farmer and start again.
 *
 * ## Replacing fingers on file
 *
 * Reading a finger already on file is offered to somebody who may recapture
 * (farmers.recapture_biometrics) or under a recapture permit. With a permit,
 * Save replaces EVERY finger on file with the set read here, so the set must
 * hold all the required fingers. Without one, each finger read replaces only
 * itself.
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

const nameOf = (finger: string) => FINGER_NAMES[finger] ?? finger;

export default function FingerCapture({
  farmer,
  scannerReady,
  onDone,
  doneLabel = "Next person",
  canRecapture = false,
  recapturePermitId,
  onUnsavedChange,
}: {
  farmer: FarmerRecord;
  scannerReady: boolean;
  onDone: () => void;
  doneLabel?: string;
  /** farmers.recapture_biometrics: a finger on file may be read again and replaced. */
  canRecapture?: boolean;
  /**
   * A recapture permit the office granted for this farmer's fingers. Save
   * then replaces the whole set on file with the one read here.
   */
  recapturePermitId?: string;
  /** Told whether readings are held and not saved, so a page can warn before leaving. */
  onUnsavedChange?: (unsaved: boolean) => void;
}) {
  const [fingers, setFingers] = useState<FingersOnFile | null>(null);
  const [held, setHeld] = useState<Record<string, DeskCapture>>({});
  // Fingers picked from "Another finger". Kept on screen as their own tile
  // from the moment they are picked: before 2026-11-25 a picked finger only
  // appeared once a read succeeded, so a slow, faint or failed read made it
  // vanish and the desk looked as if it ignored the pick.
  const [added, setAdded] = useState<string[]>([]);
  const [faceMatches, setFaceMatches] = useState(false);
  const [typedId, setTypedId] = useState("");
  const [scanning, setScanning] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  // A permit is spent by the save that completes it; it is not sent again.
  const [permitUsed, setPermitUsed] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error" | "warning" | "info"; text: string } | null>(null);

  const permitId = permitUsed ? undefined : recapturePermitId;
  const mayReplace = canRecapture || permitId !== undefined;

  useEffect(() => {
    fingersOnFile(farmer.id)
      .then(setFingers)
      .catch((error) =>
        setMessage({ tone: "error", text: refusal(error, "Unable to retrieve the fingerprints on file for this beneficiary.") }),
      );
  }, [farmer.id]);

  // A photo on file means the face is the check. With no photo (somebody
  // typed on the console) the card is: the ID typed from it must be the one
  // on file. Compared here only to help; the server decides.
  const check: IdentityCheck | null = useMemo(() => {
    if (farmer.has_photo) return faceMatches ? { kind: "PHOTO" } : null;
    const typed = typedId.replace(/[\s-]+/g, "").toUpperCase();
    return typed === farmer.national_id ? { kind: "NATIONAL_ID", nationalId: typed } : null;
  }, [farmer.has_photo, farmer.national_id, faceMatches, typedId]);

  const heldFingers = Object.keys(held);

  useEffect(() => {
    onUnsavedChange?.(heldFingers.length > 0);
  }, [heldFingers.length, onUnsavedChange]);
  const onFile = fingers?.onFile ?? [];
  const shown = fingers ? [...new Set([...fingers.onFile, ...fingers.missing, ...added, ...heldFingers])] : [];
  const replacing = heldFingers.filter((f) => onFile.includes(f));
  const required = fingers?.required ?? 0;
  const shortOfSet = permitId !== undefined && heldFingers.length < required;
  const needed = fingers ? Math.max(0, required - new Set([...onFile, ...heldFingers]).size) : 0;
  const complete = fingers !== null && heldFingers.length === 0 && onFile.length >= required;
  const busy = scanning !== null || saving;

  const read = async (finger: string) => {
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
      setHeld((prev) => ({ ...prev, [finger]: { finger, ...reading } }));
      setMessage({
        tone: "info",
        text: `${nameOf(finger)} read (quality ${reading.quality}). Not saved yet: click Save when all the fingers are read.`,
      });
    } catch (error) {
      setMessage({ tone: "error", text: refusal(error, "The finger could not be read.") });
    } finally {
      setScanning(null);
    }
  };

  const save = async () => {
    if (!check || heldFingers.length === 0) return;
    setSaving(true);
    setMessage(null);
    try {
      await saveFingerprintSet(farmer.id, Object.values(held), check, permitId);
      const count = heldFingers.length;
      setHeld({});
      if (permitId) setPermitUsed(true);
      setFingers(await fingersOnFile(farmer.id));
      setMessage({ tone: "success", text: `${count} fingerprint${count === 1 ? "" : "s"} saved.` });
    } catch (error) {
      setMessage({ tone: "error", text: refusal(error, "The fingerprints were not saved. Nothing on file was changed.") });
    } finally {
      setSaving(false);
    }
  };

  const tile = (finger: string) => {
    const reading = held[finger];
    const isOnFile = onFile.includes(finger);
    const locked = isOnFile && !reading && !mayReplace;
    const label = reading ? `New · quality ${reading.quality}` : isOnFile ? "On file" : "Not taken";

    return (
      <Button
        key={finger}
        variant={reading ? "contained" : "outlined"}
        color={reading ? "primary" : isOnFile ? "success" : "inherit"}
        disabled={!check || !scannerReady || busy || locked}
        onClick={() => void read(finger)}
        startIcon={
          scanning === finger ? (
            <CircularProgress size={16} color="inherit" />
          ) : reading ? (
            <FiberNewIcon />
          ) : isOnFile ? (
            <CheckCircleIcon />
          ) : (
            <FingerprintIcon />
          )
        }
        sx={{ flexDirection: "row", justifyContent: "flex-start", textAlign: "left", minWidth: 170 }}
        title={locked ? "Only somebody allowed to recapture can replace a finger on file." : undefined}
      >
        <Box>
          <Box component="span" sx={{ display: "block", lineHeight: 1.2 }}>
            {nameOf(finger)}
          </Box>
          <Box component="span" sx={{ display: "block", fontSize: 11, fontWeight: 400, opacity: 0.85 }}>
            {label}
          </Box>
        </Box>
      </Button>
    );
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

            <Typography sx={{ fontWeight: 700, mt: 2, mb: 0.5 }}>2. Read the fingers</Typography>
            <Typography sx={{ fontSize: 13, color: "text.secondary", mb: 1 }}>
              Click a finger to read it. Read it again to replace the reading.
              {mayReplace && onFile.length > 0 ? " Fingers on file can be read again too." : ""}
              {fingers && needed > 0 ? ` ${needed} more needed.` : ""}
            </Typography>

            {fingers === null ? (
              <CircularProgress size={20} />
            ) : (
              <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap alignItems="center">
                {shown.map(tile)}
                {/* Any other finger: a scarred thumb, a missing index. */}
                <AnotherFinger
                  exclude={shown}
                  disabled={!check || !scannerReady || busy}
                  onPick={(finger) => {
                    setAdded((prev) => (prev.includes(finger) ? prev : [...prev, finger]));
                    void read(finger);
                  }}
                />
              </Stack>
            )}

            {heldFingers.length > 0 && (
              <Box sx={{ mt: 2 }}>
                <Typography sx={{ fontWeight: 700, mb: 1 }}>3. Save</Typography>
                {permitId !== undefined ? (
                  <Alert severity="warning" sx={{ mb: 1 }}>
                    Saving replaces every finger on file ({onFile.length}) with the {heldFingers.length} read here.
                    {shortOfSet ? ` Read at least ${required} fingers first.` : ""}
                  </Alert>
                ) : (
                  replacing.length > 0 && (
                    <Alert severity="warning" sx={{ mb: 1 }}>
                      Saving replaces the {replacing.map(nameOf).join(", ")} on file.
                    </Alert>
                  )
                )}
                <Stack direction="row" spacing={1}>
                  <Button
                    variant="contained"
                    disabled={!check || busy || shortOfSet}
                    startIcon={saving ? <CircularProgress size={16} color="inherit" /> : undefined}
                    onClick={() => void save()}
                  >
                    Save {heldFingers.length} fingerprint{heldFingers.length === 1 ? "" : "s"}
                  </Button>
                  <Button disabled={busy} onClick={() => setHeld({})}>
                    Discard readings
                  </Button>
                </Stack>
              </Box>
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
