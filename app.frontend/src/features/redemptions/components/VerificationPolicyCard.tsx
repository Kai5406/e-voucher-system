import { useCallback, useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  LinearProgress,
  Radio,
  RadioGroup,
  Stack,
  Switch,
  TextField,
  Typography,
} from "@mui/material";
import ShieldIcon from "@mui/icons-material/esm/Shield";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import {
  getVerificationPolicy,
  setPairsTogether,
  setPinRequired,
  setVerificationPolicy,
  type VerificationPolicyState,
} from "../api";
import type { VerificationPolicy } from "../types";

/**
 * What the counter must prove before anything is handed over.
 *
 * The coverage bar is the reason this card exists rather than a plain
 * dropdown. Tightening to fingerprint-only looks like a straight improvement
 * until you see how many validated beneficiaries have no finger on file:
 * every one of them moves onto the override path, which is one dealer's word
 * instead of a document. So the number is shown before the choice, not after.
 */
export default function VerificationPolicyCard() {
  const { can } = useAuth();
  const toast = useToast();

  const [state, setState] = useState<VerificationPolicyState | null>(null);
  const [loading, setLoading] = useState(true);
  const [open, setOpen] = useState(false);
  const [choice, setChoice] = useState<VerificationPolicy>("SECOND_FACTOR");
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const next = await getVerificationPolicy();
      setState(next);
      setChoice(next.policy);
    } catch {
      // Informational panel — a counter must not be blocked because this
      // could not be read.
      setState(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const mayChange = can("redemptions.update");
  const noteTooShort = note.trim().length < 10;

  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      const next = await setVerificationPolicy(choice, note.trim());
      setState(next);
      setOpen(false);
      setNote("");
      toast.success(`Counters now require: ${next.policy_label}.`);
    } catch (err) {
      const message =
        err && typeof err === "object" && "response" in err
          ? ((err as { response?: { data?: { message?: string } } }).response?.data?.message ??
            "Unable to change the policy.")
          : "Unable to change the policy.";
      setError(message);
    } finally {
      setSaving(false);
    }
  };

  const togglePin = async (required: boolean) => {
    try {
      setState(await setPinRequired(required));
      toast.success(required ? "Counters now ask for the member's PIN." : "The PIN is no longer required at counters.");
    } catch {
      toast.error("Unable to change the PIN setting.");
    }
  };

  const togglePairs = async (together: boolean) => {
    try {
      setState(await setPairsTogether(together));
      toast.success(
        together
          ? "Both members of a shared number must now be checked together."
          : "Members of a shared number can now be served one at a time.",
      );
    } catch {
      toast.error("Unable to change the shared-number setting.");
    }
  };

  if (loading) return <LinearProgress sx={{ mb: 2, borderRadius: 1 }} />;
  if (!state) return null;

  const coverage = state.biometric_coverage;
  const wouldExclude = state.tightening_would_exclude;

  return (
    <>
      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          p: 2.5,
          mb: 2.5,
        }}
      >
        <Stack
          direction={{ xs: "column", sm: "row" }}
          justifyContent="space-between"
          alignItems={{ sm: "center" }}
          gap={1.5}
        >
          <Stack direction="row" spacing={1.5} alignItems="flex-start">
            <ShieldIcon sx={{ fontSize: 20, color: "primary.main", mt: 0.25 }} />
            <Box>
              <Typography sx={{ fontSize: 14, fontWeight: 700 }}>
                Counters must check: {state.policy_label}
              </Typography>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary", mt: 0.25 }}>
                {state.policy_description}
              </Typography>
            </Box>
          </Stack>
          {mayChange && (
            <Button
              size="small"
              variant="outlined"
              onClick={() => setOpen(true)}
              sx={{ fontWeight: 600, flexShrink: 0 }}
            >
              Change
            </Button>
          )}
        </Stack>

        <Stack direction="row" gap={0.75} sx={{ flexWrap: "wrap", mt: 1.75 }}>
          <Chip
            size="small"
            variant="outlined"
            label={`Fingerprints on file: ${coverage.enrolled} of ${coverage.validated} (${coverage.percent}%)`}
            sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
          />
          {wouldExclude > 0 && state.policy !== "BIOMETRIC" && (
            <Chip
              size="small"
              color="warning"
              variant="outlined"
              label={`${wouldExclude} would need an override if tightened`}
              sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
            />
          )}
        </Stack>

        <Stack direction="row" alignItems="center" spacing={1} sx={{ mt: 1.5 }}>
          <FormControlLabel
            sx={{ mr: 0 }}
            control={
              <Switch
                size="small"
                checked={state.pin_required}
                disabled={!mayChange}
                onChange={(e) => void togglePin(e.target.checked)}
              />
            }
            label={<Typography sx={{ fontSize: 13, fontWeight: 600 }}>Member PIN required at the counter</Typography>}
          />
        </Stack>
        <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
          Leave this off until SMS is live. While messages are only logged, no member has received a PIN.
        </Typography>

        <Stack direction="row" alignItems="center" spacing={1} sx={{ mt: 1.5 }}>
          <FormControlLabel
            sx={{ mr: 0 }}
            control={
              <Switch
                size="small"
                checked={state.pairs_together ?? true}
                disabled={!mayChange}
                onChange={(e) => void togglePairs(e.target.checked)}
              />
            }
            label={
              <Typography sx={{ fontSize: 13, fontWeight: 600 }}>
                Shared voucher numbers: both members present and checked
              </Typography>
            }
          />
        </Stack>
        <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
          When on, the two members who share one number are each checked (PIN and fingerprint) before either is
          served. Turn off to let each come on their own.
        </Typography>
      </Box>

      <Dialog open={open} onClose={() => !saving && setOpen(false)} maxWidth="sm" fullWidth>
        <DialogTitle sx={{ fontWeight: 700 }}>Redemption verification policy</DialogTitle>
        <DialogContent dividers>
          <Stack spacing={2}>
            <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
              This change applies to future redemptions only. Each redemption records the policy
              in force at the time it was made.
            </Typography>

            <RadioGroup value={choice} onChange={(_, v) => setChoice(v as VerificationPolicy)}>
              {state.options.map((option) => (
                <FormControlLabel
                  key={option.value}
                  value={option.value}
                  control={<Radio size="small" />}
                  sx={{ alignItems: "flex-start", mb: 0.75, mr: 0 }}
                  label={
                    <Box sx={{ pt: 0.75 }}>
                      <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{option.label}</Typography>
                      <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                        {option.description}
                      </Typography>
                    </Box>
                  }
                />
              ))}
            </RadioGroup>

            {choice === "BIOMETRIC" && wouldExclude > 0 && (
              <Alert severity="warning" sx={{ fontSize: 12.5 }}>
                <strong>{wouldExclude}</strong> validated beneficiaries have no fingerprint on file.
                Under this policy, each of them will require a written override to collect, which
                relies on the dealer's declaration rather than an identity document. Enrol their
                fingerprints first where possible.
              </Alert>
            )}

            {choice === "BIOMETRIC" && (
              <Alert severity="info" sx={{ fontSize: 12.5 }}>
                Under this policy, every redemption needs a fingerprint match: on the dealer handset app,
                or at a computer with a fingerprint scanner and the scanner bridge installed.
              </Alert>
            )}

            <TextField
              size="small"
              fullWidth
              multiline
              minRows={2}
              label="Reason for change"
              placeholder="e.g. Enrolment reached 96% in both districts; PMU approved on 1 November."
              value={note}
              onChange={(e) => setNote(e.target.value)}
              helperText="Recorded in the audit trail with this change."
            />

            {error && <Alert severity="error">{error}</Alert>}
          </Stack>
        </DialogContent>
        <DialogActions sx={{ px: 3, py: 2 }}>
          <Button color="inherit" onClick={() => setOpen(false)} disabled={saving}>
            Cancel
          </Button>
          <Button
            variant="contained"
            onClick={() => void save()}
            disabled={saving || noteTooShort || choice === state.policy}
            startIcon={saving ? <CircularProgress size={14} color="inherit" /> : undefined}
            sx={{ fontWeight: 700 }}
          >
            {saving ? "Saving…" : "Apply policy"}
          </Button>
        </DialogActions>
      </Dialog>
    </>
  );
}
