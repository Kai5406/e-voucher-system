import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import axios from "axios";
import { Alert, Box, Button, Stack, TextField, Typography } from "@mui/material";
import ConfirmationNumberRoundedIcon from "@mui/icons-material/esm/ConfirmationNumberRounded";
import GroupsRoundedIcon from "@mui/icons-material/esm/GroupsRounded";
import VerifiedUserRoundedIcon from "@mui/icons-material/esm/VerifiedUserRounded";
import { useNavigate } from "react-router-dom";
import BrandLogo from "../components/brand/BrandLogo";
import { useAuth } from "../context/AuthContext";

interface Highlight {
  icon: ReactNode;
  title: string;
  desc: string;
}

const highlights: Highlight[] = [
  {
    icon: <GroupsRoundedIcon />,
    title: "Group registration",
    desc: "Onboard farmer clubs & cooperatives with built-in de-duplication.",
  },
  {
    icon: <ConfirmationNumberRoundedIcon />,
    title: "Voucher allocation",
    desc: "Issue and track subsidized fertilizer & seed vouchers.",
  },
  {
    icon: <VerifiedUserRoundedIcon />,
    title: "Secure redemption",
    desc: "Accredited agro-dealers redeem inputs with full audit trails.",
  },
];

export default function Login() {
  const { login, loading } = useAuth();
  const navigate = useNavigate();

  const [email, setEmail] = useState("admin@e-voucher.gov.mw");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const session = await login({ email, password });
      // Dealer-type users land directly on the redemption portal — they
      // have no use for the main dashboard, and the portal IS their tool.
      // Everyone else (internal staff, partners) gets the dashboard.
      navigate(session.user_type === "DEALER" ? "/dealer" : "/");
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        const firstError = data?.errors
          ? Object.values(data.errors)[0]?.[0]
          : undefined;
        setError(firstError ?? data?.message ?? "Login failed. Check your credentials.");
      } else {
        setError("Unexpected error. Please try again.");
      }
    }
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
          Ministry of Agriculture · SAPP II · IFAD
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
            Welcome back
          </Typography>
          <Typography color="text.secondary" sx={{ mb: 4 }}>
            Sign in to continue to your dashboard.
          </Typography>

          {error && (
            <Alert severity="error" sx={{ mb: 3 }}>
              {error}
            </Alert>
          )}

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

          <Typography variant="body2" color="text.secondary" sx={{ mt: 4, textAlign: "center" }}>
            Access is role-based. Contact your administrator if you can't sign in.
          </Typography>
        </Box>
      </Box>
    </Box>
  );
}
