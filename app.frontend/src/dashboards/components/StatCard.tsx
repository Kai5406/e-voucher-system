import type { ReactNode } from "react";
import { Card, CardContent, Typography } from "@mui/material";

interface StatCardProps {
  label: string;
  value: ReactNode;
  filled?: boolean;
}

export default function StatCard({ label, value, filled }: StatCardProps) {
  return (
    <Card
      sx={{
        height: "100%",
        ...(filled && { border: "none", bgcolor: "primary.main", color: "#fff" }),
      }}
    >
      <CardContent>
        <Typography
          sx={{
            fontSize: 12,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: filled ? "inherit" : "text.secondary",
            opacity: filled ? 0.85 : 1,
            fontWeight: 700,
          }}
        >
          {label}
        </Typography>
        <Typography variant="h3" sx={{ mt: 1 }}>
          {value}
        </Typography>
      </CardContent>
    </Card>
  );
}
