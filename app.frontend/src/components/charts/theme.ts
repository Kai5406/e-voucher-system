import type { SxProps, Theme } from "@mui/material";
import { useTheme } from "@mui/material/styles";

/**
 * Maps the MUI theme palette to an ordered chart palette. Series without an
 * explicit `color` get assigned colors from this list in order.
 */
export function useChartPalette(): string[] {
  const theme = useTheme();
  return [
    theme.palette.primary.main,
    theme.palette.secondary.main,
    theme.palette.primary.light,
    theme.palette.warning.main,
    theme.palette.error.main,
    theme.palette.success.light ?? theme.palette.success.main,
    theme.palette.primary.dark,
    "#5d6f62",
  ];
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
  const gridColor = "rgba(15, 23, 42, 0.06)";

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
      strokeDasharray: "3 4",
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
