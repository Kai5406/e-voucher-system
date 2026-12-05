import { Box } from "@mui/material";
import { BarChart as MuiBarChart } from "@mui/x-charts/BarChart";
import { useChartPalette, useChartStyles } from "./theme";
import type { BarChartProps } from "./types";

export default function BarChart({
  series,
  categories,
  height = 280,
  stacked = false,
  horizontal = false,
  valueFormatter,
  ariaLabel,
  engineProps,
}: BarChartProps) {
  const palette = useChartPalette();
  const { sx } = useChartStyles();

  const muiSeries = series.map((s, index) => ({
    data: s.data,
    label: s.name,
    color: s.color ?? palette[index % palette.length],
    stack: stacked ? "stack" : undefined,
    valueFormatter: valueFormatter
      ? (value: number | null) => valueFormatter(value)
      : undefined,
  }));

  const showLegend = series.length > 1;
  // Thin bars with air between them; a full band reads as a block.
  const axis = { scaleType: "band" as const, data: categories, categoryGapRatio: 0.45, barGapRatio: 0.15 };

  return (
    <Box aria-label={ariaLabel} sx={{ width: "100%" }}>
      <MuiBarChart
        height={height}
        layout={horizontal ? "horizontal" : "vertical"}
        series={muiSeries}
        xAxis={horizontal ? undefined : [axis]}
        yAxis={horizontal ? [axis] : undefined}
        grid={horizontal ? { vertical: true } : { horizontal: true }}
        borderRadius={4}
        margin={{
          top: showLegend ? 48 : 16,
          right: 24,
          bottom: 36,
          left: horizontal ? 132 : 52,
        }}
        slotProps={{
          legend: {
            hidden: !showLegend,
            position: { vertical: "top", horizontal: "middle" },
            itemMarkWidth: 10,
            itemMarkHeight: 10,
            padding: 0,
            labelStyle: { fontSize: 12.5, fontWeight: 600 },
          },
        }}
        sx={sx}
        {...engineProps}
      />
    </Box>
  );
}
