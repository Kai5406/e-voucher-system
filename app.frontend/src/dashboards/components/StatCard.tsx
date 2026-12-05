import type { ReactNode } from "react";
import { Link as RouterLink } from "react-router-dom";
import { Box, Card, CardActionArea, CardContent, Skeleton, Stack, Typography } from "@mui/material";
import { TONE_ICON, useStatusColors, type StatusTone } from "../../components/charts/status";

interface StatCardProps {
  label: string;
  /** The number. `null` while loading draws a placeholder of the same size. */
  value: ReactNode | null;
  /** One line under the number: "412 of 1,204 lines", "38 today". */
  hint?: ReactNode;
  /**
   * What the number means, when it means good or bad. Shows as an icon and
   * colours the meter; the number itself stays in the text colour.
   */
  tone?: StatusTone;
  /** A thin bar under the number for a share, 0–100. */
  meter?: number;
  /** Where the tile goes when clicked: the list behind the number. */
  to?: string;
}

/**
 * A dashboard number. Label, the number large in tabular figures, an
 * optional meter and one line of context. A tile that has a list behind it
 * opens that list, so a worrying number is one click from the people in it.
 */
export default function StatCard({ label, value, hint, tone, meter, to }: StatCardProps) {
  const { fill, text } = useStatusColors();
  const Icon = tone ? TONE_ICON[tone] : null;

  const body = (
    <CardContent sx={{ p: 2.25, "&:last-child": { pb: 2.25 } }}>
      <Stack direction="row" alignItems="center" justifyContent="space-between" gap={1}>
        <Typography sx={{ fontSize: 13, fontWeight: 600, color: "text.secondary" }}>{label}</Typography>
        {Icon && tone && <Icon aria-hidden sx={{ fontSize: 18, color: text[tone] }} />}
      </Stack>
      <Typography
        component="div"
        sx={{
          mt: 0.75,
          fontFamily: '"Albert Sans", "Manrope", sans-serif',
          fontWeight: 800,
          fontSize: 32,
          lineHeight: 1.1,
          letterSpacing: "-0.02em",
          fontVariantNumeric: "tabular-nums",
        }}
      >
        {value === null ? <Skeleton width="55%" /> : value}
      </Typography>
      {meter !== undefined && (
        <Box
          role="meter"
          aria-label={label}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={Math.round(meter)}
          sx={{ mt: 1.25, height: 6, borderRadius: 3, bgcolor: "action.hover", overflow: "hidden" }}
        >
          <Box
            sx={{
              width: `${Math.max(0, Math.min(100, meter))}%`,
              height: "100%",
              borderRadius: 3,
              bgcolor: tone ? fill[tone] : "primary.main",
              transition: "width .4s cubic-bezier(.2,.8,.2,1)",
            }}
          />
        </Box>
      )}
      {hint && (
        <Typography component="div" sx={{ mt: 1, fontSize: 12.5, color: "text.secondary", fontVariantNumeric: "tabular-nums" }}>
          {hint}
        </Typography>
      )}
    </CardContent>
  );

  return (
    <Card sx={{ height: "100%" }}>
      {to ? (
        <CardActionArea component={RouterLink} to={to} sx={{ height: "100%", alignItems: "flex-start" }}>
          {body}
        </CardActionArea>
      ) : (
        body
      )}
    </Card>
  );
}
