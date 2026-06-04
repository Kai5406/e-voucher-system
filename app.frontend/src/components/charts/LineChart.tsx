import { Box } from "@mui/material";
import { LineChart as MuiLineChart } from "@mui/x-charts/LineChart";
import { useChartPalette, useChartStyles } from "./theme";
import type { LineChartProps } from "./types";

export default function LineChart({
  series,
  categories,
  area = false,
  smooth = true,
  height = 280,
  valueFormatter,
  ariaLabel,
  engineProps,
}: LineChartProps) {
  const palette = useChartPalette();
  const { sx } = useChartStyles();

  const muiSeries = series.map((s, index) => ({
    data: s.data,
    label: s.name,
    color: s.color ?? palette[index % palette.length],
    area,
    curve: smooth ? ("monotoneX" as const) : ("linear" as const),
    showMark: false,
    valueFormatter: valueFormatter
      ? (value: number | null) => valueFormatter(value)
      : undefined,
  }));

  const showLegend = series.length > 1;

  return (
    <Box aria-label={ariaLabel} sx={{ width: "100%" }}>
      <MuiLineChart
        height={height}
        series={muiSeries}
        xAxis={[{ scaleType: "point", data: categories }]}
        grid={{ horizontal: true }}
        margin={{ top: showLegend ? 48 : 16, right: 24, bottom: 36, left: 52 }}
        slotProps={{
          legend: {
            hidden: !showLegend,
            position: { vertical: "top", horizontal: "middle" },
            itemMarkWidth: 10,
            itemMarkHeight: 10,
            padding: 0,
          },
        }}
        sx={sx}
        {...engineProps}
      />
    </Box>
  );
}
