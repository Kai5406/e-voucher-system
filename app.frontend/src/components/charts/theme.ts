import type { SxProps, Theme } from "@mui/material";
import { useTheme } from "@mui/material/styles";

/** Series colours in a fixed order, tested for colour-blind separation. */
const SLOTS = {
  light: ["#f47230", "#00b894", "#f2a600", "#ee7fac", "#008a17", "#6a4ce2", "#ec4647"],
  dark: ["#e76624", "#00a888", "#d28e05", "#e24d8b", "#0aac23", "#9887ef", "#eb6263"],
};

/**
 * Colours for series that are only identity (package types, a second line).
 * Slot 1 is the office's own main colour; the rest follow a fixed order and
 * are never cycled. A series that means good or bad takes a status tone from
 * `status.ts` instead, never one of these.
 */
export function useChartPalette(): string[] {
  const theme = useTheme();
  return [theme.palette.primary.main, ...SLOTS[theme.palette.mode]];
}

const BODY_FONT = '"Manrope", "Albert Sans", sans-serif';
const DISPLAY_FONT = '"Albert Sans", "Manrope", sans-serif';

/**
 * Shared sx for every MUI x-charts chart wrapper. Targets:
 *   - all SVG `text` (so anything we forgot still picks up our font)
 *   - axis tick labels + axis lines + ticks (subtle divider color)
 *   - gridlines (faint, dashed)
 *   - legend marks (small rounded swatch) + series text
 *   - bar elements (rounded corners)
 *   - tooltip popper (card-styled, manrope, soft shadow)
 *
 * Returns both the sx and the family strings so individual charts can use
 * `Albert Sans` for big display numbers (the gauge value) while the rest of
 * the chart uses `Manrope` body.
 */
export function useChartStyles() {
  const theme = useTheme();

  const tickColor = theme.palette.text.secondary;
  const axisColor = theme.palette.divider;
  // Solid hairlines one step off the surface: a dashed grid reads as a
  // projection or a threshold, not as a grid.
  const gridColor = theme.palette.mode === "dark" ? "rgba(255, 255, 255, 0.07)" : "rgba(15, 23, 42, 0.07)";

  const sx: SxProps<Theme> = {
    fontFamily: BODY_FONT,
    "& text": { fontFamily: BODY_FONT },

    "& .MuiChartsAxis-tickLabel": {
      fontSize: 11,
      fontFamily: BODY_FONT,
      fontWeight: 500,
      fill: tickColor,
      letterSpacing: 0.2,
    },
    "& .MuiChartsAxis-label": {
      fontSize: 11,
      fontFamily: BODY_FONT,
      fontWeight: 700,
      fill: tickColor,
      letterSpacing: 0.4,
      textTransform: "uppercase",
    },
    "& .MuiChartsAxis-line": { stroke: axisColor, strokeWidth: 1 },
    "& .MuiChartsAxis-tick": { stroke: axisColor },

    "& .MuiChartsGrid-line": {
      stroke: gridColor,
      strokeWidth: 1,
    },

    "& .MuiChartsLegend-mark": { rx: 2, ry: 2 },
    "& .MuiChartsLegend-series text": {
      fontSize: 11.5,
      fontFamily: BODY_FONT,
      fontWeight: 600,
      fill: theme.palette.text.primary,
      letterSpacing: 0.2,
    },

    "& .MuiBarElement-root": {
      rx: 4,
      ry: 4,
    },

    "& .MuiAreaElement-root": { fillOpacity: 0.18 },
    "& .MuiLineElement-root": { strokeWidth: 2 },
    "& .MuiMarkElement-root": { strokeWidth: 2 },

    "& .MuiChartsTooltip-paper, & .MuiChartsTooltip-root": {
      fontFamily: BODY_FONT,
      borderRadius: 1.5,
      border: `1px solid ${theme.palette.divider}`,
      boxShadow: "0 10px 24px rgba(15, 23, 42, 0.08)",
    },
    "& .MuiChartsTooltip-table th, & .MuiChartsTooltip-table td": {
      fontFamily: BODY_FONT,
      fontSize: 12,
    },
  };

  return {
    sx,
    fonts: { body: BODY_FONT, display: DISPLAY_FONT },
    colors: { axis: axisColor, tick: tickColor, grid: gridColor },
  };
}
