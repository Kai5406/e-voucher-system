import { useCallback, useEffect, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import axios from "axios";
import { Alert, Box, Button, Stack, TextField, Typography } from "@mui/material";
import ConfirmationNumberRoundedIcon from "@mui/icons-material/esm/ConfirmationNumberRounded";
import GroupsRoundedIcon from "@mui/icons-material/esm/GroupsRounded";
import VerifiedUserRoundedIcon from "@mui/icons-material/esm/VerifiedUserRounded";
import { useNavigate } from "react-router-dom";
import BrandLogo from "../components/brand/BrandLogo";
import { useAuth } from "../context/AuthContext";
import { switchChallengeChannel } from "../lib/api";
import type { LoginChallenge, Session, TwoFactorChannel } from "../types/auth";

/**
 * Enough typed to be worth submitting: six digits from an app or an SMS, or
 * a recovery code. Deliberately not a strict format check — the server is
 * the judge, and a client that refuses to submit leaves the user with no
 * way to find out why.
 */
function codeLooksComplete(code: string): boolean {
  return /^\d{6}$/.test(code) || /^[A-Za-z0-9]{5}-[A-Za-z0-9]{5}$/.test(code);
}

interface Highlight {
  icon: ReactNode;
  title: string;
  desc: string;
}

const highlights: Highlight[] = [
  {
    icon: <GroupsRoundedIcon />,
    title: "Group registration",
    desc: "Register farmer clubs and cooperatives with built-in de-duplication.",
  },
  {
    icon: <ConfirmationNumberRoundedIcon />,
    title: "Voucher allocation",
    desc: "Issue and track subsidized fertilizer and seed vouchers.",
  },
  {
    icon: <VerifiedUserRoundedIcon />,
    title: "Secure redemption",
    desc: "Accredited agro-dealers redeem inputs with full audit trails.",
  },
];

/** Pull the most useful message out of a Laravel error response. */
function errorMessage(err: unknown, fallback: string): string {
  if (!axios.isAxiosError(err)) return "Unexpected error. Please try again.";

  const data = err.response?.data as
    | { message?: string; errors?: Record<string, string[]> }
    | undefined;
  const firstError = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;

  return firstError ?? data?.message ?? fallback;
}

export default function Login() {
  const { login, verifyChallenge, resendChallenge, loading } = useAuth();
  const navigate = useNavigate();

  const [email, setEmail] = useState("admin@e-voucher.gov.mw");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);

  // Set when the backend answers 202: the password was right, but this device
  // is not recognised and a one-time code has been sent.
  const [challenge, setChallenge] = useState<LoginChallenge | null>(null);
  const [code, setCode] = useState("");
  const [notice, setNotice] = useState<string | null>(null);
  const [cooldown, setCooldown] = useState(0);

  // Dealer-type users land directly on the redemption portal — they have no use
  // for the main dashboard, and the portal IS their tool.
  const routeFor = useCallback(
    (session: Session) => navigate(session.user_type === "DEALER" ? "/dealer" : "/"),
    [navigate],
  );

  // Everything this account could use instead of what it is being asked for.
  const otherChannels = (challenge?.available_channels ?? []).filter(
    (choice) => choice.channel !== challenge?.channel,
  );

  // Counts the resend button back down to enabled.
  useEffect(() => {
    if (cooldown <= 0) return;
    const timer = setTimeout(() => setCooldown((n) => n - 1), 1000);
    return () => clearTimeout(timer);
  }, [cooldown]);

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const result = await login({ email, password });

      if (result.status === "challenge") {
        setChallenge(result.challenge);
        // Null for an authenticator app, which makes its own new code every
        // thirty seconds. Treated as 0 so the counter never ticks on a
        // button that is not there.
        setCooldown(result.challenge.resend_after_seconds ?? 0);
        setNotice(result.message);
        return;
      }

      routeFor(result.session);
    } catch (err) {
      setError(errorMessage(err, "Sign-in failed. Check your email address and password."));
    }
  };

  const onVerify = async (e: FormEvent) => {
    e.preventDefault();
    if (!challenge) return;
    setError(null);
    try {
      routeFor(await verifyChallenge(challenge.id, code));
    } catch (err) {
      setCode("");
      setError(errorMessage(err, "The verification code was not accepted."));
    }
  };

  /**
   * Answer the same challenge a different way.
   *
   * The server consumes the old challenge and returns a new one, so this
   * replaces what we are holding rather than keeping both — holding the old
   * id would mean verifying against a challenge that is already spent.
   */
  const onSwitchChannel = async (channel: TwoFactorChannel) => {
    if (!challenge) return;
    setError(null);
    try {
      const next = await switchChallengeChannel(challenge.id, channel);
      setChallenge(next);
      setCode("");
      setCooldown(next.resend_after_seconds ?? 0);
      setNotice(
        next.channel === "TOTP"
          ? "Enter the code shown in your authenticator app."
          : `A verification code has been sent to ${next.destination}.`,
      );
    } catch (err) {
      setError(errorMessage(err, "Unable to switch to the selected verification method."));
    }
  };

  const onResend = async () => {
    if (!challenge) return;
    setError(null);
    try {
      const refreshed = await resendChallenge(challenge.id);
      setChallenge(refreshed);
      setCooldown(refreshed.resend_after_seconds ?? 0);
      setNotice(`A new verification code has been sent to ${refreshed.destination}.`);
    } catch (err) {
      setError(errorMessage(err, "Unable to send another code at this time. Please wait and try again."));
    }
  };

  const onStartOver = () => {
    setChallenge(null);
    setCode("");
    setError(null);
    setNotice(null);
    setPassword("");
  };

  return (
    <Box sx={{ minHeight: "100vh", display: "flex" }}>
      {/* Brand panel */}
      <Box
        sx={{
          display: { xs: "none", md: "flex" },
          flex: 1.1,
          position: "relative",
          overflow: "hidden",
          flexDirection: "column",
          justifyContent: "space-between",
          p: { md: 6, lg: 8 },
          color: "#fff",
          // Hero blends UNDP blue into the SAPP II programme green at the
          // bottom so the logo's ring rhymes with the gradient rather than
          // sitting on top of a flat blue panel.
          background:
            "linear-gradient(155deg, #004f88 0%, #006eb6 45%, #2e7d32 100%)",
        }}
      >
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            top: -120,
            right: -80,
            width: 360,
            height: 360,
            borderRadius: "50%",
            bgcolor: "secondary.main",
            opacity: 0.18,
            filter: "blur(8px)",
          }}
        />
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            bottom: -140,
            left: -100,
            width: 420,
            height: 420,
            borderRadius: "50%",
            bgcolor: "#4a9fdb",
            opacity: 0.25,
            filter: "blur(12px)",
          }}
        />

        <Stack direction="row" spacing={2} alignItems="center" sx={{ position: "relative" }}>
          <BrandLogo size={56} tile />
          <Box sx={{ lineHeight: 1.15 }}>
            <Typography
              sx={{
                fontWeight: 800,
                fontSize: 12,
                letterSpacing: 1.5,
                textTransform: "uppercase",
                opacity: 0.85,
              }}
            >
              SAPP II
            </Typography>
            <Typography sx={{ fontWeight: 800, fontSize: 20, letterSpacing: 0.3 }}>
              e-Voucher System
            </Typography>
          </Box>
        </Stack>

        <Box sx={{ position: "relative", maxWidth: 520 }}>
          <Typography variant="h3" sx={{ lineHeight: 1.1, mb: 2 }}>
            Farm inputs, delivered with trust.
          </Typography>
          <Typography sx={{ opacity: 0.85, fontSize: 18, mb: 5 }}>
            Digitizing farm input redemption for SAPP II — registering groups,
            allocating vouchers, and redeeming subsidized inputs transparently
            across Malawi.
          </Typography>

          <Stack spacing={2.5}>
            {highlights.map((h) => (
              <Stack key={h.title} direction="row" spacing={2} alignItems="flex-start">
                <Box
                  sx={{
                    width: 40,
                    height: 40,
                    flexShrink: 0,
                    borderRadius: 1.5,
                    display: "grid",
                    placeItems: "center",
                    bgcolor: "rgba(255,255,255,0.14)",
                  }}
                >
                  {h.icon}
                </Box>
                <Box>
                  <Typography sx={{ fontWeight: 700 }}>{h.title}</Typography>
                  <Typography sx={{ opacity: 0.8, fontSize: 14 }}>{h.desc}</Typography>
                </Box>
              </Stack>
            ))}
          </Stack>
        </Box>

        <Typography sx={{ position: "relative", opacity: 0.75, fontSize: 13 }}>
          {/* Neutral: this page is shared by every office, before anyone
              has chosen one. The donor's name comes after signing in. */}
          Ministry of Agriculture · SAPP II
        </Typography>
      </Box>

      {/* Form panel */}
      <Box
        sx={{
          flex: 1,
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          p: { xs: 3, sm: 6 },
          bgcolor: "background.default",
        }}
      >
        <Box sx={{ width: "100%", maxWidth: 400 }}>
          <Stack
            direction="row"
            spacing={1.5}
            alignItems="center"
            sx={{ display: { xs: "flex", md: "none" }, mb: 4 }}
          >
            <BrandLogo size={44} />
            <Box sx={{ lineHeight: 1.15 }}>
              <Typography
                sx={{
                  fontWeight: 800,
                  fontSize: 10.5,
                  letterSpacing: 1.3,
                  textTransform: "uppercase",
                  color: "success.dark",
                }}
              >
                SAPP II
              </Typography>
              <Typography sx={{ fontWeight: 800, fontSize: 17, color: "primary.dark" }}>
                e-Voucher System
              </Typography>
            </Box>
          </Stack>

          <Typography variant="h4" sx={{ mb: 0.5 }}>
            {challenge ? "Verify your identity" : "Sign in"}
          </Typography>
          <Typography color="text.secondary" sx={{ mb: 4 }}>
            {challenge
              ? challenge.channel === "TOTP"
                ? "Open your authenticator app and enter the code displayed."
                : `A 6-digit code has been sent to ${challenge.destination}. Enter it to complete sign-in.`
              : "Sign in to continue to the e-Voucher System."}
          </Typography>

          {challenge?.delivery_is_logged && (
            /* Said out loud rather than hidden. On a server with no mail
               transport and no SMS gateway the code is only written to a log
               file — which is not a second factor, and an administrator who
               is not told believes it is. */
            <Alert severity="warning" sx={{ mb: 3 }}>
              Email and SMS delivery are not configured on this server, so the
              code was written to the server log only. Obtain the code from your
              administrator, then set up an authenticator app.
            </Alert>
          )}

          {error && (
            <Alert severity="error" sx={{ mb: 3 }}>
              {error}
            </Alert>
          )}

          {!error && notice && challenge && (
            <Alert severity="info" sx={{ mb: 3 }}>
              {notice}
            </Alert>
          )}

          {challenge ? (
            /* Step two. Shown only when the device is unrecognised — a bound
               device signs in with the password alone, so a dealer at a till
               is not asked for a code every morning. */
            <form onSubmit={onVerify}>
              <Stack spacing={2.5}>
                <TextField
                  label={challenge.channel === "TOTP" ? "Authenticator code" : "Verification code"}
                  value={code}
                  onChange={(e) =>
                    setCode(
                      // A recovery code is letters, digits and a hyphen, and
                      // it is typed into this same box — at the one moment it
                      // exists for, when the phone is gone. Stripping
                      // non-digits here used to make that impossible.
                      e.target.value.replace(/[^A-Za-z0-9-]/g, "").slice(0, 11),
                    )
                  }
                  /* one-time-code lets iOS and Android offer the SMS straight
                     from the keyboard instead of making the user switch apps */
                  autoComplete="one-time-code"
                  inputMode="numeric"
                  autoFocus
                  required
                  fullWidth
                  helperText={`Expires ${new Date(challenge.expires_at).toLocaleTimeString()} · ${challenge.attempts_remaining} attempts remaining`}
                  inputProps={{ maxLength: 11, style: { letterSpacing: 6, fontSize: 22 } }}
                />
                <Button
                  type="submit"
                  variant="contained"
                  size="large"
                  disabled={loading || !codeLooksComplete(code)}
                  sx={{ py: 1.3 }}
                >
                  {loading ? "Verifying…" : "Verify and sign in"}
                </Button>
                <Stack direction="row" justifyContent="space-between" alignItems="center">
                  <Button size="small" onClick={onStartOver} disabled={loading}>
                    Use a different account
                  </Button>
                  {/* An authenticator app makes a new code every thirty
                      seconds on its own, so there is nothing to resend and a
                      button offering it would only confuse. */}
                  {challenge.can_resend && (
                    <Button size="small" onClick={onResend} disabled={loading || cooldown > 0}>
                      {cooldown > 0 ? `Resend in ${cooldown}s` : "Resend code"}
                    </Button>
                  )}
                </Stack>

                {otherChannels.length > 0 && (
                  <Box>
                    <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                      Alternative verification methods
                    </Typography>
                    <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
                      {otherChannels.map((choice) => (
                        <Button
                          key={choice.channel}
                          size="small"
                          variant="outlined"
                          disabled={loading}
                          onClick={() => onSwitchChannel(choice.channel)}
                        >
                          Use {choice.label.toLowerCase()}
                        </Button>
                      ))}
                    </Stack>
                  </Box>
                )}
              </Stack>
            </form>
          ) : (
            <form onSubmit={onSubmit}>
              <Stack spacing={2.5}>
                <TextField
                  label="Email"
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  autoComplete="username"
                  required
                  fullWidth
                />
                <TextField
                  label="Password"
                  type="password"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  autoComplete="current-password"
                  required
                  fullWidth
                />
                <Button
                  type="submit"
                  variant="contained"
                  size="large"
                  disabled={loading}
                  sx={{ py: 1.3 }}
                >
                  {loading ? "Signing in…" : "Sign in"}
                </Button>
              </Stack>
            </form>
          )}

          <Typography variant="body2" color="text.secondary" sx={{ mt: 4, textAlign: "center" }}>
            {challenge
              ? "If you did not request this code, your password may be compromised. Notify your administrator immediately."
              : "Access is role-based. Contact your administrator if you are unable to sign in."}
          </Typography>
        </Box>
      </Box>
    </Box>
  );
}
