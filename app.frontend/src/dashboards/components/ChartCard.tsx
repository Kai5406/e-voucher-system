import type { ReactNode } from "react";
import { Box, Card, CardContent, Typography } from "@mui/material";

interface ChartCardProps {
  title: string;
  subtitle?: string;
  children: ReactNode;
}

export default function ChartCard({ title, subtitle, children }: ChartCardProps) {
  return (
    <Card sx={{ height: "100%" }}>
      <CardContent>
        <Typography variant="h6" sx={{ mb: subtitle ? 0.25 : 1.5 }}>
          {title}
        </Typography>
        {subtitle && (
          <Typography sx={{ fontSize: 12, color: "text.secondary", mb: 1.5 }}>
            {subtitle}
          </Typography>
        )}
        <Box sx={{ minHeight: 240 }}>{children}</Box>
      </CardContent>
    </Card>
  );
}
