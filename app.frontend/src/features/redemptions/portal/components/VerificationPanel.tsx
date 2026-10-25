import {
  Alert,
  Box,
  Chip,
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

export interface VerificationChoice {
  method: VerificationMethod | null;
  note: string;
}

interface VerificationPanelProps {
  verification: LookupVerification;
  /** Who is actually standing at the counter — the one who has to be proved. */
  subjectName: string;
  /** Finger positions on file for that person. Empty means never enrolled. */
  subjectFingers: string[];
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
 * Fingerprint matching is not offered in the browser: the matcher lives in the
 * scanner's SDK on a handset. Saying so plainly is better than greying out a
 * radio button and letting the dealer guess why.
 */
export default function VerificationPanel({
  verification,
  subjectName,
  subjectFingers,
  value,
  onChange,
  mayOverride,
  disabled = false,
}: VerificationPanelProps) {
  const biometricOnly = verification.policy === "BIOMETRIC";
  const cardAccepted = verification.accepted_methods.some((m) => m.value === "NATIONAL_ID");

  // What this console can actually do. The fingerprint option is never
  // offered here, because this browser has no scanner and no matcher.
  const choices: { method: VerificationMethod; label: string; hint: string }[] = [];
  if (cardAccepted) {
    choices.push({
      method: "NATIONAL_ID",
      label: `${subjectName} showed their national ID card`,
      hint: "Check that the photo and the name match the person in front of you.",
    });
  }
  if (mayOverride) {
    choices.push({
      method: "OVERRIDE",
      label: "Hand over with no second factor",
      hint: "You are vouching for this hand-over by name. It is recorded and read by the programme office.",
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
          How did you check this is the right person?
        </Typography>
        <Chip
          size="small"
          variant="outlined"
          label={verification.policy_label}
          sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
        />
      </Stack>

      <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 1.5 }}>
        The voucher number proves the entitlement exists. It does not prove who is collecting it.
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

      {/* Fingerprint matching needs a scanner, which a browser does not have.
          Said once, plainly, rather than left as a missing option. */}
      {biometricOnly && (
        <Alert severity="error" sx={{ fontSize: 12.5, mb: 1.5 }}>
          This programme requires a fingerprint match, and a fingerprint cannot be scanned in a web
          browser. Redeem on the dealer handset app.
          {mayOverride
            ? " If that is not possible, you can authorise this hand-over below — it will be recorded as an override."
            : " An administrator can authorise an exception if the beneficiary cannot wait."}
        </Alert>
      )}

      {choices.length === 0 ? (
        <Alert severity="warning" sx={{ fontSize: 12.5 }}>
          There is nothing this screen can check. Redeem on the dealer handset app, where the
          fingerprint can be scanned.
        </Alert>
      ) : (
        <RadioGroup
          value={value.method ?? ""}
          onChange={(_, v) => onChange({ ...value, method: v as VerificationMethod })}
        >
          {choices.map(({ method, label, hint }) => {
            const Icon = ICON[method];
            return (
              <FormControlLabel
                key={method}
                value={method}
                disabled={disabled}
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
            label="Why is this going out with nothing checked?"
            placeholder="e.g. Both hands bandaged after an accident; the group chairperson vouched for him."
            value={value.note}
            disabled={disabled}
            onChange={(e) => onChange({ ...value, note: e.target.value })}
            error={noteTooShort && value.note.length > 0}
            helperText={
              noteTooShort
                ? "A sentence, please. This is kept against your name."
                : "Kept against your name and read by the programme office."
            }
          />
          <Alert severity="warning" sx={{ fontSize: 12.5 }}>
            Every override is counted and reviewed. A run of them from one shop is the pattern this
            record exists to show.
          </Alert>
        </Stack>
      )}

      {value.method === null && choices.length > 0 && (
        <Typography sx={{ fontSize: 12.5, color: "warning.dark", mt: 1.25, fontWeight: 600 }}>
          Choose one before you confirm. Nothing is pre-selected on purpose.
        </Typography>
      )}
    </Box>
  );
}
