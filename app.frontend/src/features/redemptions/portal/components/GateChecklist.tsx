import { Box, Stack, Typography } from "@mui/material";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import type { LookupGates } from "../types";

const LABELS: Record<keyof LookupGates, { pass: string; fail: string }> = {
  farmer_validated: {
    pass: "Farmer is validated",
    fail: "Farmer is not validated",
  },
  voucher_active: {
    pass: "Voucher is active",
    fail: "Voucher is not active",
  },
  season_active: {
    pass: "Season is active",
    fail: "Season is closed",
  },
  not_expired: {
    pass: "Voucher has not expired",
    fail: "Voucher has expired",
  },
};

interface GateChecklistProps {
  gates: LookupGates;
}

/**
 * Four-gate readiness checklist shown on the review screen. A bright tick
 * per passing gate, a muted X with explanation per failing one. Designed
 * so a dealer can scan in one glance and know whether to proceed.
 */
export default function GateChecklist({ gates }: GateChecklistProps) {
  const entries = (Object.entries(gates) as [keyof LookupGates, boolean][]).map(([k, v]) => ({
    key: k,
    passed: v,
    label: v ? LABELS[k].pass : LABELS[k].fail,
  }));

  return (
    <Stack
      direction="row"
      sx={{
        flexWrap: "wrap",
        gap: 1,
      }}
    >
      {entries.map((e) => (
        <Box
          key={e.key}
          sx={{
            display: "inline-flex",
            alignItems: "center",
            gap: 0.75,
            px: 1.25,
            py: 0.625,
            borderRadius: 999,
            border: 1,
            borderColor: e.passed ? "rgba(0,110,182,0.25)" : "rgba(198,40,40,0.25)",
            bgcolor: e.passed ? "rgba(0,110,182,0.06)" : "rgba(198,40,40,0.06)",
          }}
        >
          {e.passed ? (
            <CheckCircleIcon sx={{ fontSize: 16, color: "success.main" }} />
          ) : (
            <CancelIcon sx={{ fontSize: 16, color: "error.main" }} />
          )}
          <Typography
            sx={{
              fontSize: 12,
              fontWeight: 600,
              color: e.passed ? "success.dark" : "error.dark",
            }}
          >
            {e.label}
          </Typography>
        </Box>
      ))}
    </Stack>
  );
}
