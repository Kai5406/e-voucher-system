import { Box, Typography, useTheme } from "@mui/material";
import { Gauge, gaugeClasses } from "@mui/x-charts/Gauge";
import { useChartStyles } from "./theme";
import type { GaugeChartProps } from "./types";

export default function GaugeChart({
  value,
  height = 220,
  label,
  thresholds,
  ariaLabel,
  engineProps,
}: GaugeChartProps) {
  const theme = useTheme();
  const { fonts } = useChartStyles();

  const fill = (() => {
    if (thresholds?.danger !== undefined && value <= thresholds.danger) return theme.palette.error.main;
    if (thresholds?.warning !== undefined && value <= thresholds.warning) return theme.palette.warning.main;
    return theme.palette.primary.main;
  })();

  return (
    <Box aria-label={ariaLabel} sx={{ width: "100%", textAlign: "center" }}>
      <Gauge
        height={height}
        value={value}
        valueMin={0}
        valueMax={100}
        startAngle={-110}
        endAngle={110}
        innerRadius="72%"
        outerRadius="100%"
        cornerRadius="50%"
        text={({ value: v }) => `${v}%`}
        sx={{
          fontFamily: fonts.body,
          [`& .${gaugeClasses.valueArc}`]: { fill },
          [`& .${gaugeClasses.referenceArc}`]: { fill: theme.palette.action.hover },
          [`& .${gaugeClasses.valueText}`]: {
            fontSize: 30,
            fontWeight: 800,
            fontFamily: fonts.display,
            fill: theme.palette.text.primary,
          },
        }}
        {...engineProps}
      />
      {label && (
        <Typography
          sx={{
            mt: 0.5,
            fontSize: 11.5,
            color: "text.secondary",
            textTransform: "uppercase",
            letterSpacing: 0.8,
            fontWeight: 700,
            fontFamily: fonts.body,
          }}
        >
          {label}
        </Typography>
      )}
    </Box>
  );
}
