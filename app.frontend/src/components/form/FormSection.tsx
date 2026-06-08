import type { ComponentType, ReactNode } from "react";
import { Box, Stack, Typography, type SvgIconProps } from "@mui/material";

interface FormSectionProps {
  /** Eyebrow icon (small accent, optional). */
  icon?: ComponentType<SvgIconProps>;
  /** Section title — Albert Sans, large. */
  title: string;
  /** Optional supporting line under the title. */
  description?: ReactNode;
  children: ReactNode;
}

/**
 * One titled section inside a form. Card-style, with an Albert Sans title,
 * optional one-line description, and a body slot. Always render multiple
 * `<FormSection>`s in a `<Stack>` so they breathe naturally.
 */
export default function FormSection({ icon: Icon, title, description, children }: FormSectionProps) {
  return (
    <Box
      sx={{
        borderRadius: 2,
        border: 1,
        borderColor: "divider",
        bgcolor: "background.paper",
        overflow: "hidden",
        // Stop flex parents (e.g. the drawer's scrollable body) from
        // shrinking the section past its content — combined with the
        // `overflow: hidden` above, shrinking would crop the fields.
        flexShrink: 0,
      }}
    >
      <Stack
        direction="row"
        alignItems="flex-start"
        gap={1.5}
        sx={{
          px: { xs: 2.25, sm: 3 },
          pt: 2.25,
          pb: 1.5,
          borderBottom: 1,
          borderColor: "divider",
          bgcolor: "rgba(0,110,182,0.025)",
        }}
      >
        {Icon && (
          <Box
            sx={{
              width: 32,
              height: 32,
              borderRadius: 1.25,
              display: "grid",
              placeItems: "center",
              bgcolor: "rgba(0,110,182,0.10)",
              color: "primary.main",
              flexShrink: 0,
              mt: 0.125,
            }}
          >
            <Icon sx={{ fontSize: 18 }} />
          </Box>
        )}
        <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
          <Typography
            sx={{
              fontFamily: '"Albert Sans", sans-serif',
              fontSize: 15.5,
              fontWeight: 700,
              color: "text.primary",
              lineHeight: 1.25,
            }}
          >
            {title}
          </Typography>
          {description && (
            <Typography
              sx={{ fontSize: 12.5, color: "text.secondary", mt: 0.5, lineHeight: 1.5 }}
            >
              {description}
            </Typography>
          )}
        </Box>
      </Stack>

      <Box
        sx={{
          px: { xs: 2.25, sm: 3 },
          py: 2.5,
          // Siblings inside a section (multiple FieldGrids, Controllers,
          // helper rows) breathe with a consistent vertical rhythm — fixes
          // the "second FieldGrid sits on top of the previous one" cramp.
          display: "flex",
          flexDirection: "column",
          gap: 2.5,
        }}
      >
        {children}
      </Box>
    </Box>
  );
}
