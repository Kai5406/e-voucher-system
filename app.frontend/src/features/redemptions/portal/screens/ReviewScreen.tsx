import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Stack,
  Typography,
} from "@mui/material";
import ArrowBackIcon from "@mui/icons-material/esm/ArrowBack";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import LocationOnIcon from "@mui/icons-material/esm/LocationOn";
import WarningAmberIcon from "@mui/icons-material/esm/WarningAmber";
import GateChecklist from "../components/GateChecklist";
import type { LookupResult } from "../types";

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((p) => p[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

function formatDate(iso: string | null): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString(undefined, {
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

const TYPE_LABEL: Record<string, string> = {
  FERTILIZER: "Fertilizer",
  SEEDS: "Seeds",
  COMBO: "Combo",
};

const TYPE_COLOR: Record<string, "primary" | "warning" | "success" | "default"> = {
  FERTILIZER: "success",
  SEEDS: "warning",
  COMBO: "primary",
};

const STATUS_TONE: Record<
  string,
  { label: string; bg: string; fg: string; border: string }
> = {
  ISSUED: {
    label: "Ready to redeem",
    bg: "rgba(0,110,182,0.08)",
    fg: "#004f88",
    border: "rgba(0,110,182,0.25)",
  },
  REDEEMED: {
    label: "Already redeemed",
    bg: "rgba(245,124,0,0.08)",
    fg: "#e65100",
    border: "rgba(245,124,0,0.25)",
  },
  CANCELLED: {
    label: "Cancelled",
    bg: "rgba(28,43,31,0.06)",
    fg: "#37474f",
    border: "rgba(28,43,31,0.15)",
  },
  EXPIRED: {
    label: "Expired",
    bg: "rgba(198,40,40,0.08)",
    fg: "#b71c1c",
    border: "rgba(198,40,40,0.25)",
  },
};

interface ReviewScreenProps {
  result: LookupResult;
  onBack: () => void;
  onConfirm: () => void;
  busy: boolean;
  error: string | null;
}

export default function ReviewScreen({
  result,
  onBack,
  onConfirm,
  busy,
  error,
}: ReviewScreenProps) {
  const { voucher, farmer, package: pkg, season, redemption, dealer_match, gates, ready_to_redeem } =
    result;

  const tone = STATUS_TONE[voucher.status] ?? STATUS_TONE.ISSUED;
  const districtMismatch =
    dealer_match && !dealer_match.matches && voucher.status === "ISSUED";

  return (
    <Stack spacing={2.5}>
      {/* Header banner */}
      <Box
        sx={{
          borderRadius: 3,
          overflow: "hidden",
          border: 1,
          borderColor: tone.border,
          bgcolor: tone.bg,
        }}
      >
        <Stack
          direction={{ xs: "column", sm: "row" }}
          alignItems={{ sm: "center" }}
          justifyContent="space-between"
          gap={1.5}
          sx={{ px: 3, py: 2 }}
        >
          <Box>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: tone.fg,
                opacity: 0.8,
              }}
            >
              {tone.label}
            </Typography>
            <Typography
              sx={{
                fontFamily: "monospace",
                fontSize: 22,
                fontWeight: 800,
                letterSpacing: 1,
                color: tone.fg,
                mt: 0.25,
              }}
            >
              {voucher.code}
            </Typography>
          </Box>
          <Stack direction="row" spacing={1} alignItems="center">
            <Chip
              size="small"
              color={TYPE_COLOR[voucher.package_type]}
              label={TYPE_LABEL[voucher.package_type]}
              sx={{ fontWeight: 600 }}
            />
            {season && (
              <Chip
                size="small"
                variant="outlined"
                label={`Season ${season.name}`}
                sx={{ fontWeight: 600 }}
              />
            )}
          </Stack>
        </Stack>
      </Box>

      {/* Body grid: farmer + package */}
      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: { xs: "1fr", md: "1fr 1.1fr" },
          gap: 2,
        }}
      >
        {/* Farmer card */}
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            p: 2.5,
          }}
        >
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
              mb: 1.5,
            }}
          >
            Beneficiary
          </Typography>
          {farmer ? (
            <Stack spacing={2}>
              <Stack direction="row" spacing={1.5} alignItems="center">
                <Box
                  sx={{
                    width: 48,
                    height: 48,
                    borderRadius: "50%",
                    display: "grid",
                    placeItems: "center",
                    bgcolor: "rgba(0,110,182,0.12)",
                    color: "primary.dark",
                    fontSize: 16,
                    fontWeight: 700,
                    lineHeight: 1,
                    flexShrink: 0,
                  }}
                >
                  {initials(farmer.full_name)}
                </Box>
                <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                  <Typography sx={{ fontSize: 16, fontWeight: 700, lineHeight: 1.25 }}>
                    {farmer.full_name}
                  </Typography>
                  <Typography
                    sx={{
                      fontSize: 12,
                      color: "text.secondary",
                      fontFamily: "monospace",
                      lineHeight: 1.3,
                    }}
                  >
                    {farmer.farmer_code} · {farmer.phone}
                  </Typography>
                </Box>
              </Stack>

              {farmer.group && (
                <Box
                  sx={{
                    display: "flex",
                    alignItems: "center",
                    gap: 0.75,
                    fontSize: 13,
                    color: "text.secondary",
                  }}
                >
                  <LocationOnIcon sx={{ fontSize: 16, color: "text.disabled" }} />
                  <Typography sx={{ fontSize: 13 }}>
                    <Box component="span" sx={{ color: "text.primary", fontWeight: 600 }}>
                      {farmer.group.name}
                    </Box>{" "}
                    · {farmer.group.district}
                    {farmer.village ? `, ${farmer.village}` : farmer.group.epa ? `, ${farmer.group.epa}` : ""}
                  </Typography>
                </Box>
              )}

              <Stack direction="row" gap={0.75} sx={{ flexWrap: "wrap" }}>
                <Chip
                  size="small"
                  label={farmer.gender === "M" ? "Male" : "Female"}
                  variant="outlined"
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
                <Chip
                  size="small"
                  label={`${farmer.age} yrs`}
                  variant="outlined"
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
                <Chip
                  size="small"
                  label={`HH ${farmer.household_size}`}
                  variant="outlined"
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
              </Stack>
            </Stack>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
              No farmer linked to this voucher.
            </Typography>
          )}
        </Box>

        {/* Package card */}
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            p: 2.5,
          }}
        >
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
              mb: 1.5,
            }}
          >
            Package — what to hand over
          </Typography>
          {pkg ? (
            <Stack spacing={1.5}>
              <Typography sx={{ fontSize: 16, fontWeight: 700 }}>{pkg.name}</Typography>
              {pkg.items.length === 0 ? (
                <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
                  No items listed on this package.
                </Typography>
              ) : (
                <Stack spacing={0.75}>
                  {pkg.items.map((item, i) => (
                    <Stack
                      key={i}
                      direction="row"
                      alignItems="center"
                      justifyContent="space-between"
                      sx={{
                        px: 1.5,
                        py: 1,
                        borderRadius: 1.5,
                        bgcolor: "rgba(0,110,182,0.04)",
                        border: 1,
                        borderColor: "rgba(0,110,182,0.10)",
                      }}
                    >
                      <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                        {item.input_name}
                      </Typography>
                      <Typography
                        sx={{
                          fontSize: 13.5,
                          fontWeight: 800,
                          color: "primary.dark",
                          fontVariantNumeric: "tabular-nums",
                        }}
                      >
                        {item.quantity} {item.unit}
                      </Typography>
                    </Stack>
                  ))}
                </Stack>
              )}
            </Stack>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
              No package linked.
            </Typography>
          )}
        </Box>
      </Box>

      {/* Gates */}
      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          p: 2.5,
        }}
      >
        <Typography
          sx={{
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
            mb: 1.25,
          }}
        >
          Readiness checks
        </Typography>
        <GateChecklist gates={gates} />
        {districtMismatch && (
          <Alert
            severity="warning"
            icon={<WarningAmberIcon fontSize="inherit" />}
            sx={{ mt: 2, fontSize: 13 }}
          >
            District mismatch — this farmer is registered in{" "}
            <strong>{dealer_match!.farmer_district}</strong>, but your shop is in{" "}
            <strong>{dealer_match!.dealer_district}</strong>. Verify identity before redeeming.
          </Alert>
        )}
        {voucher.status === "REDEEMED" && redemption && (
          <Alert severity="info" sx={{ mt: 2, fontSize: 13 }}>
            Already redeemed on <strong>{formatDate(redemption.redeemed_at)}</strong>
            {redemption.dealer && (
              <>
                {" "}
                at <strong>{redemption.dealer.shop_name}</strong> (
                <Box component="span" sx={{ fontFamily: "monospace" }}>
                  {redemption.dealer.shop_code}
                </Box>
                )
              </>
            )}
            .
          </Alert>
        )}
      </Box>

      {error && <Alert severity="error">{error}</Alert>}

      {/* Action bar */}
      <Stack
        direction={{ xs: "column-reverse", sm: "row" }}
        spacing={1.5}
        sx={{ pt: 0.5 }}
      >
        <Button
          variant="text"
          color="inherit"
          startIcon={<ArrowBackIcon />}
          onClick={onBack}
          disabled={busy}
          sx={{ fontWeight: 600 }}
        >
          Look up another
        </Button>
        <Box sx={{ flex: 1 }} />
        <Button
          variant="contained"
          size="large"
          color="primary"
          startIcon={busy ? <CircularProgress size={16} color="inherit" /> : <CheckCircleIcon />}
          disabled={!ready_to_redeem || busy}
          onClick={onConfirm}
          sx={{ fontWeight: 700, fontSize: 14, py: 1.25, minWidth: 220 }}
        >
          {busy ? "Redeeming…" : "Confirm redemption"}
        </Button>
      </Stack>
    </Stack>
  );
}
