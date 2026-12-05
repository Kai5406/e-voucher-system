import { Box, Stack, Tooltip, Typography } from "@mui/material";
import { useTheme } from "@mui/material/styles";
import { TONE_ICON, useStatusColors, type StatusTone } from "./status";

export interface Segment {
  key: string;
  label: string;
  value: number;
  /** A status tone, for parts that mean good or bad. */
  tone?: StatusTone;
  /** A plain colour, for parts that are only identity (package types). */
  color?: string;
}

interface SegmentedBarProps {
  segments: Segment[];
  /** Names the whole, for screen readers: "Vouchers by status". */
  ariaLabel: string;
  /** Formats an amount. Default: grouped digits. */
  format?: (value: number) => string;
  /** Hide the legend, when the card already names the parts. */
  hideLegend?: boolean;
}

/** Text inside a filled part: near-black on the pale fills, white otherwise. */
const DARK_INK: Record<"light" | "dark", StatusTone[]> = {
  light: ["warning", "neutral"],
  dark: ["good", "warning"],
};

/**
 * One whole, split into its parts: a tall bar, each part its own block with
 * its share printed inside when it fits, and a legend under it with the
 * icon, the name and the amount.
 *
 * Used instead of a donut: parts side by side on one line are read by
 * length, which people judge far better than angles, and the legend's icons
 * and words carry the meaning without colour.
 */
export default function SegmentedBar({ segments, ariaLabel, format, hideLegend }: SegmentedBarProps) {
  const theme = useTheme();
  const mode = theme.palette.mode;
  const { fill, text } = useStatusColors();
  const fmt = format ?? ((n: number) => n.toLocaleString());

  const total = segments.reduce((sum, s) => sum + Math.max(0, s.value), 0);
  const shown = segments.filter((s) => s.value > 0);
  const share = (n: number) => (total === 0 ? 0 : (n / total) * 100);
  const shareText = (n: number) => {
    const p = share(n);
    return p > 0 && p < 1 ? "<1%" : `${Math.round(p)}%`;
  };
  const colourOf = (s: Segment) => s.color ?? (s.tone ? fill[s.tone] : theme.palette.primary.main);
  const inkOf = (s: Segment) => (s.tone && DARK_INK[mode].includes(s.tone) ? "#0b0b0b" : "#ffffff");

  const summary = `${ariaLabel}: ${segments.map((s) => `${s.label} ${fmt(s.value)} (${shareText(s.value)})`).join(", ")}`;

  return (
    <Box>
      <Box
        role="img"
        aria-label={summary}
        sx={{
          display: "flex",
          gap: "2px",
          height: 28,
          width: "100%",
          borderRadius: 1,
          overflow: "hidden",
          bgcolor: total === 0 ? "action.hover" : "transparent",
        }}
      >
        {shown.map((s) => (
          <Tooltip key={s.key} title={`${s.label}: ${fmt(s.value)} (${shareText(s.value)})`} arrow>
            <Box
              sx={{
                // Width is the share and nothing else: no padding on a part
                // too small for its label, or a 1% part draws as 3%.
                flexGrow: s.value,
                flexBasis: 0,
                minWidth: 4,
                bgcolor: colourOf(s),
                borderRadius: "4px",
                display: "flex",
                alignItems: "center",
                px: share(s.value) >= 8 ? 1 : 0,
                overflow: "hidden",
                transition: "filter .15s ease-out",
                "&:hover": { filter: "brightness(1.08)" },
              }}
            >
              {share(s.value) >= 8 && (
                <Typography
                  component="span"
                  sx={{ fontSize: 12, fontWeight: 700, color: inkOf(s), fontVariantNumeric: "tabular-nums", whiteSpace: "nowrap" }}
                >
                  {shareText(s.value)}
                </Typography>
              )}
            </Box>
          </Tooltip>
        ))}
      </Box>

      {!hideLegend && (
        <Stack component="ul" sx={{ listStyle: "none", m: 0, p: 0, mt: 1.5 }} gap={0.75}>
          {segments.map((s) => {
            const Icon = s.tone ? TONE_ICON[s.tone] : null;
            return (
              <Stack component="li" key={s.key} direction="row" alignItems="center" gap={1} sx={{ minHeight: 24 }}>
                {Icon ? (
                  <Icon sx={{ fontSize: 17, color: s.tone ? text[s.tone] : "text.secondary" }} />
                ) : (
                  <Box sx={{ width: 10, height: 10, borderRadius: "3px", bgcolor: colourOf(s), mx: "3.5px" }} />
                )}
                <Typography sx={{ fontSize: 13, flex: 1, minWidth: 0 }} noWrap>
                  {s.label}
                </Typography>
                <Typography sx={{ fontSize: 13, fontWeight: 700, fontVariantNumeric: "tabular-nums" }}>{fmt(s.value)}</Typography>
                <Typography
                  sx={{ fontSize: 12, color: "text.secondary", width: 40, textAlign: "right", fontVariantNumeric: "tabular-nums" }}
                >
                  {shareText(s.value)}
                </Typography>
              </Stack>
            );
          })}
        </Stack>
      )}
    </Box>
  );
}
