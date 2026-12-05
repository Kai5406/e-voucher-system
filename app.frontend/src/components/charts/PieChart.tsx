import { Box } from "@mui/material";
import { PieChart as MuiPieChart } from "@mui/x-charts/PieChart";
import { useChartPalette, useChartStyles } from "./theme";
import type { PieChartProps } from "./types";

export default function PieChart({
  data,
  donut = false,
  height = 280,
  showLegend = true,
  outerRadius = 112,
  valueFormatter,
  ariaLabel,
  engineProps,
}: PieChartProps) {
  const palette = useChartPalette();
  const { sx, fonts } = useChartStyles();

  const muiData = data.map((d, index) => ({
    id: index,
    label: d.label,
    value: d.value,
    color: d.color ?? palette[index % palette.length],
  }));

  // Default tooltip formatter: "value (percent)". Premium touch — the number
  // *and* its share are both visible on hover without the caller having to
  // wire a formatter.
  const total = muiData.reduce((sum, d) => sum + d.value, 0);
  const defaultFormatter = ({ value }: { value: number }) => {
    const pct = total > 0 ? Math.round((value / total) * 100) : 0;
    return `${value.toLocaleString()} (${pct}%)`;
  };

  return (
    <Box aria-label={ariaLabel} sx={{ width: "100%" }}>
      <MuiPieChart
        height={height}
        series={[
          {
            data: muiData,
            innerRadius: donut ? Math.round(outerRadius * 0.66) : 0,
            outerRadius,
            paddingAngle: donut ? 2 : 1,
            cornerRadius: donut ? 6 : 2,
            arcLabel: undefined,
            valueFormatter: valueFormatter
              ? ({ value }) => valueFormatter(value)
              : defaultFormatter,
          },
        ]}
        slotProps={{
          legend: {
            hidden: !showLegend,
            direction: "column",
            position: { vertical: "middle", horizontal: "right" },
            itemMarkWidth: 10,
            itemMarkHeight: 10,
            labelStyle: { fontSize: 12, fontFamily: fonts.body, fontWeight: 600 },
          },
        }}
        margin={{ top: 12, right: showLegend ? 140 : 12, bottom: 12, left: 12 }}
        sx={sx}
        {...engineProps}
      />
    </Box>
  );
}
