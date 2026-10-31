import { type FormEvent, useRef } from "react";
import {
  Box,
  Button,
  CircularProgress,
  InputAdornment,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import QrCodeScannerIcon from "@mui/icons-material/esm/QrCodeScanner";
import SearchIcon from "@mui/icons-material/esm/Search";
import ArrowForwardIcon from "@mui/icons-material/esm/ArrowForward";
import type { DealerDashboard } from "../types";
import TodayStrip from "../components/TodayStrip";
import RecentRedemptionsCard from "../components/RecentRedemptionsCard";

interface ScanScreenProps {
  code: string;
  setCode: (next: string) => void;
  onLookup: () => void;
  busy: boolean;
  error: string | null;
  dashboard: DealerDashboard | null;
}

export default function ScanScreen({
  code,
  setCode,
  onLookup,
  busy,
  error,
  dashboard,
}: ScanScreenProps) {
  const inputRef = useRef<HTMLInputElement>(null);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    onLookup();
  };

  return (
    <Stack spacing={2.5}>
      {dashboard && (
        <TodayStrip
          count={dashboard.today.count}
          vouchers={dashboard.today.vouchers}
          byType={dashboard.today.by_package_type}
          district={dashboard.dealer?.district}
        />
      )}

      <Box
        component="form"
        onSubmit={submit}
        sx={{
          position: "relative",
          borderRadius: 3,
          p: { xs: 3, md: 4 },
          overflow: "hidden",
          background: "linear-gradient(135deg, #ffffff 0%, #f4f8f4 100%)",
          border: 1,
          borderColor: "divider",
          boxShadow: "0 10px 28px rgba(0, 110, 182, 0.06)",
        }}
      >
        {/* Decorative voucher silhouette */}
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            right: -40,
            top: -40,
            width: 220,
            height: 220,
            borderRadius: "50%",
            background: "radial-gradient(circle, rgba(0,110,182,0.10) 0%, transparent 70%)",
            pointerEvents: "none",
          }}
        />

        <Stack spacing={2.5} sx={{ maxWidth: 560, mx: "auto", position: "relative" }}>
          <Stack alignItems="center" spacing={1}>
            <Box
              sx={{
                width: 56,
                height: 56,
                borderRadius: 2,
                display: "grid",
                placeItems: "center",
                bgcolor: "rgba(0,110,182,0.10)",
                color: "primary.main",
              }}
            >
              <QrCodeScannerIcon sx={{ fontSize: 32 }} />
            </Box>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontSize: { xs: 22, md: 26 },
                fontWeight: 700,
                color: "text.primary",
                textAlign: "center",
                lineHeight: 1.2,
              }}
            >
              Redeem a voucher
            </Typography>
            <Typography
              sx={{
                fontSize: 13,
                color: "text.secondary",
                textAlign: "center",
                maxWidth: 360,
              }}
            >
              Scan the QR code on the farmer's voucher, or enter the code. Codes are in the format{" "}
              <Box component="span" sx={{ fontFamily: "monospace", color: "text.primary" }}>
                V-XXXXXXXX
              </Box>
              .
            </Typography>
          </Stack>

          <TextField
            inputRef={inputRef}
            autoFocus
            fullWidth
            hiddenLabel
            placeholder="V-XXXXXXXX"
            value={code}
            onChange={(e) => setCode(e.target.value.toUpperCase())}
            error={Boolean(error)}
            helperText={error ?? " "}
            FormHelperTextProps={{
              sx: { textAlign: "center", fontSize: 12, mt: 0.5, minHeight: 18 },
            }}
            InputProps={{
              sx: {
                fontSize: 26,
                fontFamily: "monospace",
                fontWeight: 700,
                letterSpacing: 2,
                textAlign: "center",
                py: 0.5,
                "& input": { textAlign: "center" },
              },
              startAdornment: (
                <InputAdornment position="start">
                  <SearchIcon sx={{ fontSize: 22, color: "text.disabled" }} />
                </InputAdornment>
              ),
            }}
          />

          <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5}>
            <Button
              type="submit"
              variant="contained"
              size="large"
              fullWidth
              disabled={busy || !code.trim()}
              endIcon={busy ? <CircularProgress size={16} color="inherit" /> : <ArrowForwardIcon />}
              sx={{ fontWeight: 700, fontSize: 14, py: 1.25 }}
            >
              {busy ? "Looking up…" : "Look up voucher"}
            </Button>
            <Button
              type="button"
              variant="outlined"
              size="large"
              startIcon={<QrCodeScannerIcon />}
              disabled
              sx={{ fontWeight: 600, fontSize: 13, py: 1.25, whiteSpace: "nowrap" }}
              title="QR scanning is not yet available"
            >
              Scan QR
            </Button>
          </Stack>
        </Stack>
      </Box>

      {dashboard && <RecentRedemptionsCard recent={dashboard.recent} />}
    </Stack>
  );
}
