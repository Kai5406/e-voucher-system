import type { ReactNode } from "react";
import { Box } from "@mui/material";

interface FieldGridProps {
  /** Desktop columns (1 / 2 / 3). Mobile is always 1. Default 2. */
  cols?: 1 | 2 | 3;
  children: ReactNode;
}

/**
 * Responsive field grid for form sections. Use:
 *   <FieldGrid cols={2}>
 *     <FormField ...>...</FormField>
 *     <FormField ...>...</FormField>
 *   </FieldGrid>
 *
 * Use `<Box sx={{ gridColumn: '1 / -1' }}>` on a child to span the full row
 * (handy for textareas, full-width inputs that share a section with a 2-col
 * pair above).
 */
export default function FieldGrid({ cols = 2, children }: FieldGridProps) {
  const desktop = cols === 1 ? "minmax(0, 1fr)" : `repeat(${cols}, minmax(0, 1fr))`;

  return (
    <Box
      sx={{
        display: "grid",
        gridTemplateColumns: { xs: "minmax(0, 1fr)", md: desktop },
        gap: 2,
      }}
    >
      {children}
    </Box>
  );
}
