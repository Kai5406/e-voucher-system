/**
 * App-wide chart contract. Consumers import only from `components/charts`;
 * no page imports `@mui/x-charts` or `echarts` directly. This is the seam
 * that lets us switch engines (or use different ones per chart) freely.
 */

export interface ChartSeries {
  name: string;
  data: number[];
  color?: string;
}

export interface BarChartProps {
  series: ChartSeries[];
  categories: string[];
  height?: number;
  stacked?: boolean;
  horizontal?: boolean;
  valueFormatter?: (value: number | null) => string;
  ariaLabel?: string;
  /** Escape hatch — forwarded to the underlying library when you genuinely need it. */
  engineProps?: Record<string, unknown>;
}

export interface LineChartProps {
  series: ChartSeries[];
  categories: string[];
  area?: boolean;
  smooth?: boolean;
  height?: number;
  valueFormatter?: (value: number | null) => string;
  ariaLabel?: string;
  engineProps?: Record<string, unknown>;
}

export interface PieDatum {
  label: string;
  value: number;
  color?: string;
}

export interface PieChartProps {
  data: PieDatum[];
  donut?: boolean;
  height?: number;
  showLegend?: boolean;
  /** Outer radius in px. Default 112; the donut hole is two thirds of it. */
  outerRadius?: number;
  valueFormatter?: (value: number) => string;
  ariaLabel?: string;
  engineProps?: Record<string, unknown>;
}

export interface GaugeChartProps {
  /** 0–100 */
  value: number;
  height?: number;
  label?: string;
  /** Below `warning` → amber; below `danger` → red. */
  thresholds?: { warning?: number; danger?: number };
  ariaLabel?: string;
  engineProps?: Record<string, unknown>;
}
