import { Box, Chip, Stack, Typography } from "@mui/material";
import HistoryIcon from "@mui/icons-material/esm/History";
import type { DealerDashboard } from "../types";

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

function relativeTime(iso: string | null): string {
  if (!iso) return "—";
  const d = new Date(iso);
  const diff = (Date.now() - d.getTime()) / 1000;
  if (diff < 60) return "just now";
  if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
  if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
  return d.toLocaleDateString(undefined, { month: "short", day: "numeric" });
}

interface RecentRedemptionsCardProps {
  recent: DealerDashboard["recent"];
}

export default function RecentRedemptionsCard({ recent }: RecentRedemptionsCardProps) {
  return (
    <Box
      sx={{
        borderRadius: 2,
        border: 1,
        borderColor: "divider",
        bgcolor: "background.paper",
        overflow: "hidden",
      }}
    >
      <Stack
        direction="row"
        alignItems="center"
        gap={1}
        sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider" }}
      >
        <HistoryIcon sx={{ fontSize: 16, color: "text.secondary" }} />
        <Typography
          sx={{
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
          }}
        >
          Recent redemptions
        </Typography>
      </Stack>

      {recent.length === 0 ? (
        <Box sx={{ p: 4, textAlign: "center" }}>
          <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
            No redemptions yet. Your first one will appear here.
          </Typography>
        </Box>
      ) : (
        <Stack divider={<Box sx={{ borderBottom: 1, borderColor: "divider" }} />}>
          {recent.map((r) => (
            <Stack
              key={r.id}
              direction="row"
              alignItems="center"
              justifyContent="space-between"
              gap={1.5}
              sx={{ px: 2.5, py: 1.5 }}
            >
              <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                <Typography
                  sx={{
                    fontSize: 13,
                    fontWeight: 600,
                    fontFamily: "monospace",
                    lineHeight: 1.3,
                  }}
                >
                  {r.voucher_code ?? "—"}
                </Typography>
                <Typography
                  sx={{
                    fontSize: 11.5,
                    color: "text.secondary",
                    lineHeight: 1.3,
                    overflow: "hidden",
                    textOverflow: "ellipsis",
                    whiteSpace: "nowrap",
                  }}
                >
                  {r.farmer_name ?? "—"}
                  {r.input ? ` · ${r.input}` : ""}
                </Typography>
              </Box>
              <Stack direction="row" alignItems="center" gap={1}>
                {r.package_type && (
                  <Chip
                    size="small"
                    color={TYPE_COLOR[r.package_type] ?? "default"}
                    label={TYPE_LABEL[r.package_type]}
                    sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                  />
                )}
                <Typography sx={{ fontSize: 11.5, color: "text.disabled", whiteSpace: "nowrap" }}>
                  {relativeTime(r.redeemed_at)}
                </Typography>
              </Stack>
            </Stack>
          ))}
        </Stack>
      )}
    </Box>
  );
}
