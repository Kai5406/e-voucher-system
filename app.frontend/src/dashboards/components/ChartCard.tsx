import type { ReactNode } from "react";
import { Box, Card, CardContent, Stack, Typography } from "@mui/material";

interface ChartCardProps {
  title: string;
  subtitle?: string;
  /** A link or control at the right of the title. */
  action?: ReactNode;
  /** Minimum body height. Default 0: the content decides. */
  minHeight?: number;
  children: ReactNode;
}

/** A titled card around one chart or one breakdown. */
export default function ChartCard({ title, subtitle, action, minHeight = 0, children }: ChartCardProps) {
  return (
    <Card sx={{ height: "100%" }}>
      <CardContent sx={{ p: 2.25, "&:last-child": { pb: 2.25 } }}>
        <Stack direction="row" alignItems="flex-start" justifyContent="space-between" gap={2} sx={{ mb: 2 }}>
          <Box sx={{ minWidth: 0 }}>
            <Typography sx={{ fontSize: 15, fontWeight: 700, lineHeight: 1.3 }}>{title}</Typography>
            {subtitle && (
              <Typography sx={{ fontSize: 12.5, color: "text.secondary", mt: 0.25 }}>{subtitle}</Typography>
            )}
          </Box>
          {action && <Box sx={{ flexShrink: 0 }}>{action}</Box>}
        </Stack>
        <Box sx={{ minHeight }}>{children}</Box>
      </CardContent>
    </Card>
  );
}
