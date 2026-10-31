import { useCallback, useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Divider,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import QRCode from "qrcode";
import {
  confirmAuthenticatorEnrolment,
  disableAuthenticator,
  fetchTwoFactorStatus,
  regenerateRecoveryCodes,
  startAuthenticatorEnrolment,
} from "../../../lib/api";
import { useToast } from "../../../lib/toast";
import type { AuthenticatorEnrolment, TwoFactorStatus } from "../../../types/auth";

/**
 * Where a user sets up the authenticator app, and the one place this console
 * tells the truth about what the server can actually deliver.
 *
 * That honesty is the point of the card. Email and SMS both "work" on a
 * server configured to write them to a log file, and a settings page that
 * lists them anyway is how a programme ends up believing it has two-factor
 * authentication when what it has is a log file. So each is shown with
 * whether it is configured, and the authenticator is offered as the one that
 * needs nothing from the ministry at all.
 *
 * The recovery codes are shown exactly once, at the moment they are made.
 * They cannot be fetched again — only replaced — because a set of codes that
 * can be re-read at any time from a logged-in session is not a backup, it is
 * a second password sitting in the UI.
 */
export default function TwoFactorCard() {
  const toast = useToast();

  const [status, setStatus] = useState<TwoFactorStatus | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);

  // Enrolment in progress: the secret to show, and the code typed back.
  const [enrolment, setEnrolment] = useState<AuthenticatorEnrolment | null>(null);
  const [qrDataUrl, setQrDataUrl] = useState<string | null>(null);
  const [code, setCode] = useState("");
  const [error, setError] = useState<string | null>(null);

  // Shown once, then gone.
  const [recoveryCodes, setRecoveryCodes] = useState<string[] | null>(null);

  // Guarded actions ask for the password in place.
  const [password, setPassword] = useState("");
  const [passwordFor, setPasswordFor] = useState<"disable" | "regenerate" | null>(null);

  const load = useCallback(async () => {
    try {
      setStatus(await fetchTwoFactorStatus());
    } catch {
      setError("Unable to load your security settings.");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  // The QR is drawn in the browser from the otpauth:// string, so the secret
  // never has to travel as an image and the server never has to render one.
  useEffect(() => {
    if (!enrolment) {
      setQrDataUrl(null);
      return;
    }

    let cancelled = false;
    QRCode.toDataURL(enrolment.provisioning_uri, { width: 232, margin: 1 })
      .then((url) => {
        if (!cancelled) setQrDataUrl(url);
      })
      .catch(() => {
        // Not fatal. The typed key below it is a complete alternative, and
        // a phone with no working camera needs it anyway.
        if (!cancelled) setQrDataUrl(null);
      });

    return () => {
      cancelled = true;
    };
  }, [enrolment]);

  const onStart = async () => {
    setBusy(true);
    setError(null);
    try {
      setEnrolment(await startAuthenticatorEnrolment());
      setCode("");
    } catch {
      setError("Unable to start authenticator setup. Please try again.");
    } finally {
      setBusy(false);
    }
  };

  const onConfirm = async () => {
    setBusy(true);
    setError(null);
    try {
      setRecoveryCodes(await confirmAuthenticatorEnrolment(code));
      setEnrolment(null);
      setCode("");
      await load();
      toast.success("Authenticator app enabled.");
    } catch {
      setError(
        "The code did not match. Confirm that the phone's clock is set correctly, then " +
          "enter the code currently displayed.",
      );
    } finally {
      setBusy(false);
    }
  };

  const onGuardedAction = async () => {
    setBusy(true);
    setError(null);
    try {
      if (passwordFor === "disable") {
        await disableAuthenticator(password);
        toast.success("Authenticator app disabled.");
        setRecoveryCodes(null);
      } else {
        setRecoveryCodes(await regenerateRecoveryCodes(password));
        toast.success("New recovery codes generated. Previous codes are no longer valid.");
      }
      setPassword("");
      setPasswordFor(null);
      await load();
    } catch {
      setError("Password is incorrect.");
    } finally {
      setBusy(false);
    }
  };

  if (loading) {
    return (
      <Card sx={{ maxWidth: 720 }}>
        <CardContent sx={{ p: 3 }}>
          <CircularProgress size={22} />
        </CardContent>
      </Card>
    );
  }

  const enabled = status?.authenticator.enabled ?? false;

  return (
    <Card sx={{ maxWidth: 720 }}>
      <CardContent sx={{ p: 3 }}>
        <Stack spacing={2.25}>
          <Box>
            <Typography variant="h6">Two-step sign-in</Typography>
            <Typography variant="body2" color="text.secondary">
              An additional verification step after your password, so that a
              compromised password alone is not sufficient to sign in.
            </Typography>
          </Box>

          {error && <Alert severity="error">{error}</Alert>}

          {/* What this server can actually deliver. Shown plainly, because a
              method that is listed but not configured sends people to wait
              for a message that was never going anywhere. */}
          <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
            <Chip
              size="small"
              label={`Authenticator app · ${enabled ? "enabled" : "disabled"}`}
              color={enabled ? "success" : "default"}
              variant={enabled ? "filled" : "outlined"}
            />
            <Chip
              size="small"
              variant="outlined"
              color={status?.email.configured ? "default" : "warning"}
              label={`Email · ${status?.email.configured ? "available" : "not configured on this server"}`}
            />
            <Chip
              size="small"
              variant="outlined"
              color={status?.sms.configured ? "default" : "warning"}
              label={`SMS · ${status?.sms.configured ? "available" : "not configured on this server"}`}
            />
          </Stack>

          {!status?.email.configured && !status?.sms.configured && !enabled && (
            <Alert severity="warning">
              Email and SMS delivery are not configured on this server, so
              sign-in codes are written to the server log only. Set up an
              authenticator app to receive codes without email or SMS.
            </Alert>
          )}

          {recoveryCodes && (
            <Alert severity="info">
              <Typography sx={{ fontWeight: 700, mb: 1 }}>
                Record these codes now. They will not be shown again.
              </Typography>
              <Typography variant="body2" sx={{ mb: 1.5 }}>
                Each code grants access if your phone is unavailable, and each
                can be used only once.
              </Typography>
              <Box
                sx={{
                  display: "grid",
                  gridTemplateColumns: "repeat(auto-fill, minmax(140px, 1fr))",
                  gap: 1,
                  fontFamily: "monospace",
                  fontSize: 15,
                }}
              >
                {recoveryCodes.map((item) => (
                  <Box key={item}>{item}</Box>
                ))}
              </Box>
              <Button
                size="small"
                sx={{ mt: 1.5 }}
                onClick={() => setRecoveryCodes(null)}
              >
                I have recorded these codes
              </Button>
            </Alert>
          )}

          <Divider />

          {enrolment ? (
            <Stack spacing={2}>
              <Typography variant="body2">
                Scan this code with Google Authenticator, Microsoft Authenticator
                or a similar app, then enter the six-digit code it displays.
              </Typography>

              {qrDataUrl && (
                <Box
                  component="img"
                  src={qrDataUrl}
                  alt="Setup code for your authenticator app"
                  sx={{ width: 232, height: 232, alignSelf: "flex-start" }}
                />
              )}

              <Box>
                <Typography variant="body2" color="text.secondary">
                  If scanning is not possible, enter this key in the app:
                </Typography>
                <Typography sx={{ fontFamily: "monospace", fontSize: 16, mt: 0.5 }}>
                  {enrolment.manual_key}
                </Typography>
              </Box>

              <TextField
                label="Authenticator code"
                value={code}
                onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))}
                inputProps={{ maxLength: 6, style: { letterSpacing: 6, fontSize: 20 } }}
                sx={{ maxWidth: 220 }}
              />

              <Stack direction="row" spacing={1.5}>
                <Button
                  variant="contained"
                  disabled={busy || code.length !== 6}
                  onClick={onConfirm}
                >
                  Enable
                </Button>
                <Button disabled={busy} onClick={() => setEnrolment(null)}>
                  Cancel
                </Button>
              </Stack>
            </Stack>
          ) : passwordFor ? (
            <Stack spacing={2}>
              <Typography variant="body2">
                {passwordFor === "disable"
                  ? "Enter your password to disable the authenticator app."
                  : "Enter your password to generate new recovery codes. Previous codes will no longer be valid."}
              </Typography>
              <TextField
                label="Your password"
                type="password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                sx={{ maxWidth: 320 }}
              />
              <Stack direction="row" spacing={1.5}>
                <Button
                  variant="contained"
                  color={passwordFor === "disable" ? "error" : "primary"}
                  disabled={busy || password.length === 0}
                  onClick={onGuardedAction}
                >
                  {passwordFor === "disable" ? "Disable" : "Generate new codes"}
                </Button>
                <Button
                  disabled={busy}
                  onClick={() => {
                    setPasswordFor(null);
                    setPassword("");
                  }}
                >
                  Cancel
                </Button>
              </Stack>
            </Stack>
          ) : enabled ? (
            <Stack spacing={1.5}>
              <Typography variant="body2" color="text.secondary">
                Enabled{" "}
                {status?.authenticator.confirmed_at
                  ? new Date(status.authenticator.confirmed_at).toLocaleDateString()
                  : ""}
                . {status?.authenticator.recovery_codes_remaining ?? 0} recovery
                codes remaining.
              </Typography>
              {(status?.authenticator.recovery_codes_remaining ?? 0) <= 2 && (
                <Alert severity="warning">
                  Few recovery codes remain. Generate a new set before they are
                  used up; otherwise, losing your phone will require an
                  administrator to reset your account.
                </Alert>
              )}
              <Stack direction="row" spacing={1.5}>
                <Button onClick={() => setPasswordFor("regenerate")}>
                  Generate new recovery codes
                </Button>
                <Button color="error" onClick={() => setPasswordFor("disable")}>
                  Disable
                </Button>
              </Stack>
            </Stack>
          ) : (
            <Stack direction="row" spacing={1.5} alignItems="center">
              <Button variant="contained" disabled={busy} onClick={onStart}>
                Set up an authenticator app
              </Button>
              <Typography variant="body2" color="text.secondary">
                Works offline and at no cost.
              </Typography>
            </Stack>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
