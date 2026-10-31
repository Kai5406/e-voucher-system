import { useCallback, useEffect, useRef, useState } from "react";
import {
  Alert,
  AlertTitle,
  Box,
  Button,
  Chip,
  CircularProgress,
  FormControlLabel,
  Radio,
  RadioGroup,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import BadgeIcon from "@mui/icons-material/esm/Badge";
import WarningAmberIcon from "@mui/icons-material/esm/WarningAmber";
import type { LookupVerification, VerificationMethod } from "../types";
import { lookupIdentity, lookupErrorMessage } from "../../../identity-check/api";
import {
  BridgeError,
  scannerStatus,
  verifyFinger,
  type BridgeStatus,
} from "../../../../lib/scannerBridge";

export interface VerificationChoice {
  method: VerificationMethod | null;
  note: string;
  /**
   * What a fingerprint claim has to carry with it.
   *
   * The ticket is the server's own record that it served this beneficiary's
   * template, to this user, a moment ago. Without it `method: FINGERPRINT` is
   * a checkbox anybody could tick from a desk; the server refuses a hand-over
   * that claims a match and cannot quote one.
   */
  ticketId?: string;
  score?: number;
  finger?: string;
}

interface VerificationPanelProps {
  verification: LookupVerification;
  /** Who is actually standing at the counter — the one who has to be proved. */
  subjectName: string;
  /** Finger positions on file for that person. Empty means never enrolled. */
  subjectFingers: string[];
  /**
   * The beneficiary id of whoever must be proved — the farmer, or the group
   * leader collecting for them. Null while a leader has been chosen but not
   * named yet.
   */
  subjectId: string | null;
  value: VerificationChoice;
  onChange: (value: VerificationChoice) => void;
  /** Whether this user holds `redemptions.override_verification`. */
  mayOverride: boolean;
  disabled?: boolean;
}

const FINGER_LABEL: Record<string, string> = {
  RIGHT_THUMB: "Right thumb",
  RIGHT_INDEX: "Right index",
  RIGHT_MIDDLE: "Right middle",
  RIGHT_RING: "Right ring",
  RIGHT_LITTLE: "Right little",
  LEFT_THUMB: "Left thumb",
  LEFT_INDEX: "Left index",
  LEFT_MIDDLE: "Left middle",
  LEFT_RING: "Left ring",
  LEFT_LITTLE: "Left little",
};

const ICON: Record<VerificationMethod, typeof BadgeIcon> = {
  FINGERPRINT: FingerprintIcon,
  NATIONAL_ID: BadgeIcon,
  OVERRIDE: WarningAmberIcon,
};

/**
 * How was this person checked?
 *
 * The step that makes a voucher number stop being a password. Before this, a
 * code and a status were the whole check — survivable while every code was
 * unguessable, and not survivable once `MZS014-0001` tells you `MZS014-0002`
 * exists.
 *
 * Two things this screen does deliberately:
 *
 *  - **It does not pre-select a method.** A default here would be a check
 *    nobody performed, recorded as one. The dealer has to say what they did.
 *  - **It says what this beneficiary can offer.** "No fingerprint on file"
 *    belongs on screen while the farmer is still standing there, not at the
 *    moment Confirm is pressed.
 *
 * ## The fingerprint, on a PC
 *
 * A browser cannot reach a USB scanner and the matcher is native code, so this
 * talks to a small bridge running on the same computer. The option appears
 * only when there is actually a scanner there — a greyed-out radio button that
 * nobody can explain is worse than no option at all.
 *
 * Two rules the scan follows, both of which the server enforces again:
 *
 *  - **The stored templates go DOWN to the scanner, and a verdict comes back.**
 *    The finger that was just read never reaches this page.
 *  - **A match is only claimed with the ticket that came with it.** The ticket
 *    is the server's own record that it served this beneficiary's template, to
 *    this user, a moment ago. Without it, FINGERPRINT is a checkbox.
 *
 * Whoever is collecting is who gets scanned. When a group leader collects for
 * a member, it is the leader's finger and the leader's ticket — the member is
 * not there.
 */
export default function VerificationPanel({
  verification,
  subjectName,
  subjectFingers,
  subjectId,
  value,
  onChange,
  mayOverride,
  disabled = false,
}: VerificationPanelProps) {
  const biometricOnly = verification.policy === "BIOMETRIC";
  const cardAccepted = verification.accepted_methods.some((m) => m.value === "NATIONAL_ID");
  const fingerprintAccepted = verification.accepted_methods.some((m) => m.value === "FINGERPRINT");

  const [bridge, setBridge] = useState<BridgeStatus | null>(null);
  const [bridgeProblem, setBridgeProblem] = useState<string | null>(null);
  const [scanning, setScanning] = useState(false);
  const scanningRef = useRef(false);
  const [scanError, setScanError] = useState<string | null>(null);
  const [failedScore, setFailedScore] = useState<number | null>(null);

  /*
   * Is there a scanner on this computer?
   *
   * Polled rather than asked once: the first check runs while the page is
   * still loading its own data, which is when a probe is slowest, and an
   * operator should never have to press a button to be told the truth. Often
   * while there is nothing to use, rarely once there is.
   */
  const look = useCallback(async (quiet = false) => {
    if (!quiet) setBridgeProblem(null);
    try {
      setBridge(await scannerStatus());
    } catch (error) {
      setBridge(null);
      setBridgeProblem(error instanceof BridgeError ? error.message : null);
    }
  }, []);

  useEffect(() => {
    // Nothing to look for when a fingerprint is not one of the accepted
    // checks. Answering "is there a scanner" opens the USB device, so asking
    // when the answer cannot be used is the same waste that made the bridge
    // unreliable in the first place.
    if (!fingerprintAccepted) return;

    void look();

    const tick = () => {
      if (!scanningRef.current) void look(true);
    };

    const interval = window.setInterval(tick, bridge?.reader === "READY" ? 20_000 : 5_000);
    window.addEventListener("focus", tick);

    return () => {
      window.clearInterval(interval);
      window.removeEventListener("focus", tick);
    };
  }, [look, bridge?.reader, fingerprintAccepted]);

  // BUSY means it is reading a finger, which is still a working scanner.
  const scannerUsable = bridge?.reader === "READY" || bridge?.reader === "BUSY";
  const canScanHere = fingerprintAccepted && scannerUsable && subjectFingers.length > 0 && subjectId !== null;

  const matched = value.method === "FINGERPRINT" && value.ticketId !== undefined;

  const scan = async () => {
    if (!subjectId) return;

    setScanning(true);
    scanningRef.current = true;
    setScanError(null);
    setFailedScore(null);

    // A fresh scan replaces whatever was claimed before it. Leaving a spent
    // ticket selected while the operator tries again is how a failed check
    // ends up being confirmed.
    onChange({ method: null, note: value.note });

    try {
      const served = await lookupIdentity({ farmerId: subjectId });

      if (served.fingerprints.length === 0 || served.verificationTicket === null) {
        setScanError(
          `${subjectName} has no fingerprint on file. Fingerprint verification is not possible.`,
        );
        return;
      }

      const result = await verifyFinger(
        served.fingerprints.map((print) => ({ id: print.finger, template: print.template })),
        0,
      );

      if (!result.matched) {
        setFailedScore(result.score);
        return;
      }

      onChange({
        method: "FINGERPRINT",
        note: value.note,
        ticketId: served.verificationTicket,
        score: result.score,
        finger: result.id ?? undefined,
      });
    } catch (error) {
      setScanError(
        error instanceof BridgeError ? error.message : lookupErrorMessage(error),
      );
    } finally {
      setScanning(false);
      scanningRef.current = false;
    }
  };

  // What this console can actually do.
  const choices: { method: VerificationMethod; label: string; hint: string }[] = [];
  if (canScanHere) {
    choices.push({
      method: "FINGERPRINT",
      label: `${subjectName}'s fingerprint matched`,
      hint: "Use the scanner below. This option is set by the scanner and cannot be selected manually.",
    });
  }
  if (cardAccepted) {
    choices.push({
      method: "NATIONAL_ID",
      label: `${subjectName} presented their national ID card`,
      hint: "Confirm that the photograph and name match the person presenting the card.",
    });
  }
  if (mayOverride) {
    choices.push({
      method: "OVERRIDE",
      label: "Hand over with no second factor",
      hint: "This hand-over is recorded under your name and reviewed by the programme office.",
    });
  }

  const overrideChosen = value.method === "OVERRIDE";
  const noteTooShort = overrideChosen && value.note.trim().length < 10;

  return (
    <Box
      sx={{
        borderRadius: 2,
        border: 1,
        borderColor: value.method === null ? "warning.light" : "divider",
        bgcolor: "background.paper",
        p: 2.5,
      }}
    >
      <Stack
        direction={{ xs: "column", sm: "row" }}
        justifyContent="space-between"
        alignItems={{ sm: "center" }}
        gap={1}
        sx={{ mb: 1.25 }}
      >
        <Typography
          sx={{
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
          }}
        >
          Identity verification
        </Typography>
        <Chip
          size="small"
          variant="outlined"
          label={verification.policy_label}
          sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
        />
      </Stack>

      <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 1.5 }}>
        The voucher number confirms the entitlement. It does not confirm the identity of the person collecting.
      </Typography>

      {/* What this person can offer. On screen now, not at Confirm-time. */}
      <Stack direction="row" gap={0.75} sx={{ flexWrap: "wrap", mb: 1.5 }}>
        {subjectFingers.length > 0 ? (
          subjectFingers.map((f) => (
            <Chip
              key={f}
              size="small"
              icon={<FingerprintIcon sx={{ fontSize: 14 }} />}
              label={FINGER_LABEL[f] ?? f}
              sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
            />
          ))
        ) : (
          <Chip
            size="small"
            color="warning"
            variant="outlined"
            label={`${subjectName} has no fingerprint on file`}
            sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
          />
        )}
      </Stack>

      {/* ------------------------------------------------- the scanner itself */}

      {canScanHere && (
        <Box
          sx={{
            borderRadius: 1.5,
            border: 1,
            borderColor: matched ? "success.light" : "divider",
            bgcolor: matched ? "success.lighter" : "action.hover",
            p: 1.5,
            mb: 1.5,
          }}
        >
          <Stack direction="row" alignItems="center" gap={1.25} flexWrap="wrap">
            <Button
              variant={matched ? "outlined" : "contained"}
              size="small"
              startIcon={
                scanning ? <CircularProgress size={15} color="inherit" /> : <FingerprintIcon />
              }
              onClick={() => void scan()}
              disabled={disabled || scanning}
            >
              {scanning
                ? "Place the finger on the scanner…"
                : matched
                  ? "Scan again"
                  : `Scan ${subjectName}'s finger`}
            </Button>

            <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
              {bridge?.deviceSerial ? `Scanner ${bridge.deviceSerial}` : "Scanner on this computer"}
            </Typography>
          </Stack>

          {matched && (
            <Typography sx={{ fontSize: 12.5, color: "success.dark", fontWeight: 600, mt: 1 }}>
              Matched{value.finger ? ` on the ${FINGER_LABEL[value.finger]?.toLowerCase() ?? value.finger}` : ""}
              {value.score !== undefined ? ` · score ${value.score}` : ""}
            </Typography>
          )}

          {failedScore !== null && (
            <Alert severity="error" sx={{ fontSize: 12.5, mt: 1 }}>
              <AlertTitle sx={{ fontSize: 12.5, fontWeight: 700 }}>Fingerprint did not match</AlertTitle>
              A poorly placed finger can fail to match. Scan once more with the finger flat and still
              on the pad. If it still does not match, use another verification method.
              <Box sx={{ mt: 0.5, fontFamily: "monospace", fontSize: 11.5 }}>score {failedScore}</Box>
            </Alert>
          )}

          {scanError && (
            <Alert severity="error" sx={{ fontSize: 12.5, mt: 1 }}>
              {scanError}
            </Alert>
          )}
        </Box>
      )}

      {/* Why the fingerprint option is not here, when it is not. Said plainly
          rather than left as a missing radio button nobody can explain. */}
      {biometricOnly && !canScanHere && (
        <Alert severity="error" sx={{ fontSize: 12.5, mb: 1.5 }}>
          This programme requires a fingerprint match, and{" "}
          {subjectFingers.length === 0
            ? `${subjectName} has no fingerprint on file`
            : bridgeProblem
              ? bridgeProblem.charAt(0).toLowerCase() + bridgeProblem.slice(1)
              : "no fingerprint scanner is set up on this computer"}
          . Connect a fingerprint scanner to this computer, or process this redemption on the dealer handset app.
          {mayOverride
            ? " If that is not possible, this hand-over may be authorised below and will be recorded as an override."
            : " An administrator can authorise an exception if the beneficiary cannot wait."}
        </Alert>
      )}

      {choices.length === 0 ? (
        <Alert severity="warning" sx={{ fontSize: 12.5 }}>
          No verification method is available on this screen. Connect a fingerprint scanner to this
          computer, or process this redemption on the dealer handset app.
        </Alert>
      ) : (
        <RadioGroup
          value={value.method ?? ""}
          onChange={(_, v) => {
            // Choosing anything else drops a fingerprint claim with it. A
            // ticket left attached to a NATIONAL_ID hand-over would be a
            // record of a check that was not the one performed.
            const method = v as VerificationMethod;
            if (method === "FINGERPRINT") return;
            onChange({ method, note: value.note });
          }}
        >
          {choices.map(({ method, label, hint }) => {
            const Icon = ICON[method];
            return (
              <FormControlLabel
                key={method}
                value={method}
                // FINGERPRINT is never clickable: it is a statement about
                // what the scanner found, not a box to tick.
                disabled={disabled || (method === "FINGERPRINT" && !matched)}
                control={<Radio size="small" />}
                sx={{ alignItems: "flex-start", mb: 0.5, mr: 0 }}
                label={
                  <Box sx={{ pt: 0.75 }}>
                    <Stack direction="row" spacing={0.75} alignItems="center">
                      <Icon
                        sx={{ fontSize: 16, color: method === "OVERRIDE" ? "warning.main" : "text.disabled" }}
                      />
                      <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{label}</Typography>
                    </Stack>
                    <Typography sx={{ fontSize: 12, color: "text.secondary" }}>{hint}</Typography>
                  </Box>
                }
              />
            );
          })}
        </RadioGroup>
      )}

      {overrideChosen && (
        <Stack spacing={1} sx={{ mt: 1.5 }}>
          <TextField
            size="small"
            fullWidth
            multiline
            minRows={2}
            label="Reason for override"
            placeholder="e.g. Beneficiary's hands injured; identity confirmed by the group chairperson."
            value={value.note}
            disabled={disabled}
            onChange={(e) => onChange({ ...value, note: e.target.value })}
            error={noteTooShort && value.note.length > 0}
            helperText={
              noteTooShort
                ? "Enter at least one full sentence. This is recorded under your name."
                : "Recorded under your name and reviewed by the programme office."
            }
          />
          <Alert severity="warning" sx={{ fontSize: 12.5 }}>
            Every override is counted and reviewed. Repeated overrides from a single shop are subject
            to investigation.
          </Alert>
        </Stack>
      )}

      {value.method === null && choices.length > 0 && (
        <Typography sx={{ fontSize: 12.5, color: "warning.dark", mt: 1.25, fontWeight: 600 }}>
          Select a verification method before confirming.
        </Typography>
      )}
    </Box>
  );
}
