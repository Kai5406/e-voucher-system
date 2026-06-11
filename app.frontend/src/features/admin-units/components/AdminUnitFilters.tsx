import type { ReactNode } from "react";
import { Box, Typography } from "@mui/material";

interface AdminUnitFiltersProps {
  /** Parent-filter Autocompletes laid out horizontally. */
  children: ReactNode;
  /** Optional caption — e.g. row count. */
  caption?: string;
}

/**
 * Outer band that hosts the parent-filter dropdowns above the table.
 * Sits between the page header and the table card, matching the look of
 * the FilterChips band used on the farmer list.
 */
export default function AdminUnitFilters({ children, caption }: AdminUnitFiltersProps) {
  return (
    <Box
      sx={{
        mb: 1.5,
        px: 2,
        py: 1.25,
        borderRadius: 2,
        border: 1,
        borderColor: "divider",
        bgcolor: "background.paper",
        display: "flex",
        alignItems: "center",
        gap: 1.25,
        flexWrap: "wrap",
      }}
    >
      <Typography
        sx={{
          fontSize: 11,
          fontWeight: 700,
          letterSpacing: 0.5,
          textTransform: "uppercase",
          color: "text.secondary",
          flexShrink: 0,
        }}
      >
        Filter by
      </Typography>
      {children}
      <Box sx={{ flex: 1 }} />
      {caption && (
        <Typography sx={{ fontSize: 12, color: "text.secondary" }}>{caption}</Typography>
      )}
    </Box>
  );
}
