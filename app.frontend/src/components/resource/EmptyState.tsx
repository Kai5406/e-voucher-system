import type { ComponentType, ReactNode } from "react";
import { Box, Button, Stack, Typography, type SvgIconProps } from "@mui/material";
import InboxIcon from "@mui/icons-material/esm/Inbox";

interface EmptyStateAction {
  label: string;
  onClick: () => void;
  variant?: "contained" | "outlined" | "text";
}

interface EmptyStateProps {
  /** Optional icon to feature. Defaults to a soft inbox glyph. */
  icon?: ComponentType<SvgIconProps>;
  /** Headline — keep it short and human ("No farmers registered yet"). */
  title: string;
  /** Sub-line explaining the absence and hinting at the next action. */
  description?: ReactNode;
  /** Up to two CTA buttons (primary + secondary). */
  primary?: EmptyStateAction;
  secondary?: EmptyStateAction;
  /** Whether this empty-state sits inside a card / panel (compact) or a page (roomy). */
  size?: "compact" | "page";
}

/**
 * Tasteful empty-state: tinted icon disc, headline, description, optional CTAs.
 * Use inside ResourceTable's `slots: { noRowsOverlay }`, on a freshly loaded
 * filtered view, or as the body of a page that has no data to show.
 */
export default function EmptyState({
  icon: Icon = InboxIcon,
  title,
  description,
  primary,
  secondary,
  size = "page",
}: EmptyStateProps) {
  const compact = size === "compact";
  const discSize = compact ? 48 : 64;

  return (
    <Box
      sx={{
        textAlign: "center",
        py: compact ? 4 : 8,
        px: 3,
        display: "flex",
        flexDirection: "column",
        alignItems: "center",
      }}
    >
      <Box
        sx={{
          width: discSize,
          height: discSize,
          borderRadius: "50%",
          bgcolor: "rgba(46,125,32,0.08)",
          color: "primary.main",
          display: "grid",
          placeItems: "center",
          mb: compact ? 1.5 : 2,
        }}
      >
        <Icon sx={{ fontSize: compact ? 24 : 32 }} />
      </Box>
      <Typography
        sx={{
          fontFamily: '"Albert Sans", sans-serif',
          fontSize: compact ? 14 : 17,
          fontWeight: 700,
          color: "text.primary",
          lineHeight: 1.3,
          mb: 0.5,
        }}
      >
        {title}
      </Typography>
      {description && (
        <Typography
          sx={{
            fontSize: 13,
            color: "text.secondary",
            maxWidth: 360,
            lineHeight: 1.5,
            mb: primary || secondary ? 2 : 0,
          }}
        >
          {description}
        </Typography>
      )}
      {(primary || secondary) && (
        <Stack direction="row" spacing={1}>
          {primary && (
            <Button
              variant={primary.variant ?? "contained"}
              size="small"
              onClick={primary.onClick}
            >
              {primary.label}
            </Button>
          )}
          {secondary && (
            <Button
              variant={secondary.variant ?? "text"}
              size="small"
              color="inherit"
              onClick={secondary.onClick}
            >
              {secondary.label}
            </Button>
          )}
        </Stack>
      )}
    </Box>
  );
}
