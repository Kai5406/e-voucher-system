import { useState } from "react";
import { Navigate } from "react-router-dom";
import {
  Alert,
  Avatar,
  Box,
  Button,
  Card,
  CardActionArea,
  CardContent,
  CircularProgress,
  Stack,
  Typography,
} from "@mui/material";
import ChevronRightIcon from "@mui/icons-material/esm/ChevronRight";
import BrandLogo from "../components/brand/BrandLogo";
import { useAuth } from "../context/AuthContext";
import type { Office } from "../types/auth";

/**
 * After signing in, a person who works in two or more offices picks one.
 *
 * Each office is a separate programme with its own farmers, vouchers and
 * roles. Nothing from one is shown while working in the other, so the choice
 * comes before any page loads. Switching later is the same choice, from the
 * top bar.
 */
export default function ChooseOffice() {
  const { user, chooseOffice, logout } = useAuth();
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  const offices = user.offices ?? [];

  const pick = async (office: Office) => {
    setBusy(office.id);
    setError(null);
    try {
      await chooseOffice(office.id);
    } catch {
      setError(`Unable to open ${office.name}. Try again, or sign out and sign in again.`);
      setBusy(null);
    }
  };

  return (
    <Box sx={{ minHeight: "100vh", display: "grid", placeItems: "center", bgcolor: "background.default", px: 2 }}>
      <Box sx={{ width: "100%", maxWidth: 460 }}>
        <Stack alignItems="center" spacing={1.5} sx={{ mb: 3 }}>
          <BrandLogo size={56} />
          <Typography variant="h5" sx={{ fontWeight: 800, textAlign: "center" }}>
            Choose an office
          </Typography>
          <Typography sx={{ color: "text.secondary", textAlign: "center", fontSize: 14 }}>
            You work in more than one programme. Each one has its own farmers and vouchers. You can switch
            later from the top bar.
          </Typography>
        </Stack>

        {error && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {error}
          </Alert>
        )}

        {offices.length === 0 ? (
          <Alert severity="warning">Your account is not in any office. Ask an administrator to add you.</Alert>
        ) : (
          <Stack spacing={1.5}>
            {offices.map((office) => (
              <Card key={office.id} variant="outlined">
                <CardActionArea disabled={busy !== null} onClick={() => void pick(office)}>
                  <CardContent sx={{ display: "flex", alignItems: "center", gap: 2 }}>
                    <Avatar
                      src={office.brand.donor_logo_url ?? undefined}
                      variant="rounded"
                      sx={{
                        width: 52,
                        height: 44,
                        bgcolor: office.brand.primary_color,
                        fontWeight: 800,
                        "& img": { objectFit: "contain" },
                      }}
                    >
                      {office.code.slice(0, 2).toUpperCase()}
                    </Avatar>
                    <Box sx={{ flex: 1, minWidth: 0 }}>
                      <Typography sx={{ fontWeight: 800, fontSize: 16 }}>{office.name}</Typography>
                      <Typography sx={{ fontSize: 13, color: "text.secondary" }}>{office.brand.programme_line}</Typography>
                    </Box>
                    {busy === office.id ? <CircularProgress size={20} /> : <ChevronRightIcon color="action" />}
                  </CardContent>
                </CardActionArea>
              </Card>
            ))}
          </Stack>
        )}

        <Stack alignItems="center" sx={{ mt: 3 }}>
          <Button size="small" color="inherit" onClick={() => void logout()} disabled={busy !== null}>
            Sign out
          </Button>
        </Stack>
      </Box>
    </Box>
  );
}
