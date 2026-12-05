import { Box, Stack, Typography } from "@mui/material";
import { PieChart, useChartPalette } from "../../components/charts";

interface GenderSplitProps {
  /** Counts keyed M / F, as the API sends them. */
  counts: Record<string, number> | undefined;
  /** Names the whole for screen readers: "Registered farmers by gender". */
  ariaLabel: string;
}

/**
 * Women and men in one donut, the women's share in the middle (IFAD reports
 * against a women's target), and the counts beside it. Women and men are
 * names, not states, so they take series colours, and they keep the same
 * colour on every card.
 */
export default function GenderSplit({ counts, ariaLabel }: GenderSplitProps) {
  const palette = useChartPalette();
  const women = counts?.F ?? 0;
  const men = counts?.M ?? 0;
  const other = Object.entries(counts ?? {})
    .filter(([key]) => key !== "F" && key !== "M")
    .reduce((sum, [, n]) => sum + n, 0);
  const total = women + men + other;
  const share = (n: number) => (total === 0 ? 0 : Math.round((n / total) * 100));

  const parts = [
    { key: "F", label: "Women", value: women, color: palette[1] },
    { key: "M", label: "Men", value: men, color: palette[0] },
    ...(other > 0 ? [{ key: "X", label: "Not recorded", value: other, color: "#a3adb8" }] : []),
  ];

  return (
    <Stack direction={{ xs: "column", sm: "row" }} alignItems="center" gap={2}>
      <Box sx={{ position: "relative", width: 180, height: 180, flexShrink: 0 }}>
        <PieChart
          donut
          height={180}
          showLegend={false}
          outerRadius={84}
          ariaLabel={ariaLabel}
          data={parts.map((p) => ({ label: p.label, value: p.value, color: p.color }))}
          engineProps={{ margin: { top: 4, right: 4, bottom: 4, left: 4 }, width: 180 }}
        />
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            inset: 0,
            display: "flex",
            flexDirection: "column",
            alignItems: "center",
            justifyContent: "center",
            pointerEvents: "none",
          }}
        >
          <Typography sx={{ fontFamily: '"Albert Sans", sans-serif', fontWeight: 800, fontSize: 26, lineHeight: 1, fontVariantNumeric: "tabular-nums" }}>
            {total === 0 ? "—" : `${share(women)}%`}
          </Typography>
          <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.5 }}>women</Typography>
        </Box>
      </Box>
      <Stack component="ul" gap={1} sx={{ listStyle: "none", m: 0, p: 0, flex: 1, width: "100%" }}>
        {parts.map((p) => (
          <Stack component="li" key={p.key} direction="row" alignItems="center" gap={1}>
            <Box sx={{ width: 10, height: 10, borderRadius: "3px", bgcolor: p.color, flexShrink: 0 }} />
            <Typography sx={{ fontSize: 13, flex: 1 }}>{p.label}</Typography>
            <Typography sx={{ fontSize: 13, fontWeight: 700, fontVariantNumeric: "tabular-nums" }}>{p.value.toLocaleString()}</Typography>
            <Typography sx={{ fontSize: 12, color: "text.secondary", width: 40, textAlign: "right", fontVariantNumeric: "tabular-nums" }}>
              {share(p.value)}%
            </Typography>
          </Stack>
        ))}
        <Typography component="li" sx={{ fontSize: 12, color: "text.secondary", pt: 0.5 }}>
          {total.toLocaleString()} people
        </Typography>
      </Stack>
    </Stack>
  );
}
