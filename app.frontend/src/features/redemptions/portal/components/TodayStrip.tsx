import { Box, Stack, Typography } from "@mui/material";
import GrainIcon from "@mui/icons-material/esm/Grain";
import SpaIcon from "@mui/icons-material/esm/Spa";
import LocalFloristIcon from "@mui/icons-material/esm/LocalFlorist";
import PestControlIcon from "@mui/icons-material/esm/PestControl";
import ReceiptLongIcon from "@mui/icons-material/esm/ReceiptLong";
import type { LookupPackageType } from "../types";

interface TodayStripProps {
  /** Inputs handed over today — every one is its own transaction. */
  count: number;
  /** Distinct vouchers those inputs were on. */
  vouchers?: number;
  byType: Partial<Record<LookupPackageType, number>>;
  district?: string;
}

const TYPE_META: Record<LookupPackageType, { label: string; icon: typeof GrainIcon; color: string }> = {
  FERTILIZER: { label: "Fertilizer", icon: GrainIcon, color: "#006eb6" },
  SEEDS: { label: "Seeds", icon: LocalFloristIcon, color: "#f9a825" },
  PESTICIDES: { label: "Pesticides", icon: PestControlIcon, color: "#c62828" },
  COMBO: { label: "Combo", icon: SpaIcon, color: "#1565c0" },
};

/**
 * Above-the-fold ribbon shown on the portal idle screen — today's count
 * up front, package-type breakdown beside it. Quiet, glanceable.
 */
export default function TodayStrip({ count, vouchers, byType, district }: TodayStripProps) {
  const types = (Object.entries(byType) as [LookupPackageType, number][]).filter(([, v]) => v > 0);

  return (
    <Box
      sx={{
        display: "grid",
        gridTemplateColumns: { xs: "1fr", md: "auto 1fr" },
        gap: 2,
        alignItems: "stretch",
      }}
    >
      <Stack
        direction="row"
        alignItems="center"
        gap={1.5}
        sx={{
          px: 2.5,
          py: 1.75,
          borderRadius: 2,
          background: "linear-gradient(140deg, #004f88 0%, #006eb6 100%)",
          color: "#fff",
          minWidth: { md: 220 },
        }}
      >
        <Box
          sx={{
            width: 40,
            height: 40,
            borderRadius: 1.5,
            display: "grid",
            placeItems: "center",
            bgcolor: "rgba(255,255,255,0.16)",
          }}
        >
          <ReceiptLongIcon sx={{ fontSize: 22 }} />
        </Box>
        <Box>
          <Typography
            sx={{
              fontFamily: '"Albert Sans", sans-serif',
              fontSize: 26,
              fontWeight: 800,
              lineHeight: 1,
              fontVariantNumeric: "tabular-nums",
            }}
          >
            {count}
          </Typography>
          <Typography sx={{ fontSize: 11.5, opacity: 0.85, mt: 0.25, letterSpacing: 0.3 }}>
            {count === 1 ? "input handed over today" : "inputs handed over today"}
            {vouchers !== undefined && count > 0 && (
              <Box component="span" sx={{ opacity: 0.7 }}>
                {" "}
                · {vouchers} {vouchers === 1 ? "voucher" : "vouchers"}
              </Box>
            )}
            {district && (
              <Box component="span" sx={{ opacity: 0.7 }}>
                {" "}
                · {district}
              </Box>
            )}
          </Typography>
        </Box>
      </Stack>

      <Box
        sx={{
          display: "flex",
          alignItems: "center",
          gap: 1,
          px: 2.5,
          py: 1.5,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          flexWrap: "wrap",
        }}
      >
        {types.length === 0 ? (
          <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
            No packages dispensed yet today.
          </Typography>
        ) : (
          types.map(([t, n]) => {
            const meta = TYPE_META[t];
            const Icon = meta.icon;
            return (
              <Stack
                key={t}
                direction="row"
                alignItems="center"
                gap={1}
                sx={{
                  px: 1.5,
                  py: 0.75,
                  borderRadius: 1.5,
                  border: 1,
                  borderColor: "divider",
                  bgcolor: "background.paper",
                }}
              >
                <Box
                  sx={{
                    width: 28,
                    height: 28,
                    borderRadius: 1,
                    display: "grid",
                    placeItems: "center",
                    bgcolor: `${meta.color}14`,
                    color: meta.color,
                  }}
                >
                  <Icon sx={{ fontSize: 16 }} />
                </Box>
                <Box sx={{ lineHeight: 1.2 }}>
                  <Typography sx={{ fontSize: 17, fontWeight: 800, lineHeight: 1, fontVariantNumeric: "tabular-nums" }}>
                    {n}
                  </Typography>
                  <Typography sx={{ fontSize: 10.5, color: "text.secondary", letterSpacing: 0.4 }}>
                    {meta.label.toLowerCase()}
                  </Typography>
                </Box>
              </Stack>
            );
          })
        )}
      </Box>
    </Box>
  );
}
