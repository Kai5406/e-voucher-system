import { Box, Stack, Typography } from "@mui/material";

export interface CountItem {
  key: string;
  label: string;
  value: number | string;
  /** Accent colour for the value. Defaults to the ordinary text colour. */
  tone?: "default" | "success" | "warning" | "error" | "info";
  /** Shown under the value when the count is worth explaining. */
  hint?: string;
}

interface CountStripProps {
  items: CountItem[];
  /** Currently selected key, if the strip is acting as a filter. */
  active?: string | null;
  /** Clicking a tile selects it; clicking the active one clears. */
  onSelect?: (key: string | null) => void;
}

const TONE_COLOR: Record<NonNullable<CountItem["tone"]>, string> = {
  default: "text.primary",
  success: "success.main",
  warning: "warning.dark",
  error: "error.main",
  info: "primary.main",
};

/**
 * A compact row of counters above a list.
 *
 * Deliberately not the dashboard's big StatCard: this sits on top of a table
 * that already claims most of the viewport, and the numbers here are meant to
 * be clicked rather than admired — each tile is the filter for its own state,
 * which is how an operator actually navigates ("show me the 12 failures").
 */
export default function CountStrip({ items, active, onSelect }: CountStripProps) {
  const clickable = Boolean(onSelect);

  return (
    <Stack
      direction="row"
      spacing={1.25}
      sx={{ mb: 1.5, flexWrap: "wrap", rowGap: 1.25, alignItems: "stretch" }}
    >
      {items.map((item) => {
        const selected = active === item.key;
        return (
          <Box
            key={item.key}
            onClick={clickable ? () => onSelect?.(selected ? null : item.key) : undefined}
            sx={{
              flex: "1 1 130px",
              minWidth: 120,
              px: 1.75,
              py: 1.25,
              borderRadius: 2,
              border: 1,
              borderColor: selected ? "primary.main" : "divider",
              bgcolor: selected ? "rgba(0,110,182,0.06)" : "background.paper",
              cursor: clickable ? "pointer" : "default",
              transition: "border-color .12s ease, background-color .12s ease",
              ...(clickable && {
                "&:hover": { borderColor: selected ? "primary.dark" : "primary.light" },
              }),
            }}
          >
            <Typography
              sx={{
                fontSize: 10.5,
                fontWeight: 700,
                letterSpacing: 0.7,
                textTransform: "uppercase",
                color: "text.secondary",
              }}
            >
              {item.label}
            </Typography>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontSize: 22,
                fontWeight: 700,
                lineHeight: 1.2,
                fontVariantNumeric: "tabular-nums",
                color: TONE_COLOR[item.tone ?? "default"],
              }}
            >
              {typeof item.value === "number" ? item.value.toLocaleString() : item.value}
            </Typography>
            {item.hint && (
              <Typography sx={{ fontSize: 11, color: "text.disabled", lineHeight: 1.3 }}>
                {item.hint}
              </Typography>
            )}
          </Box>
        );
      })}
    </Stack>
  );
}
