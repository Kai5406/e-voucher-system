import type { ComponentType, ReactNode } from "react";
import { Box, Stack, Typography, type SvgIconProps } from "@mui/material";

interface IdentityCellProps {
  /** Two-letter initials when no icon is supplied. */
  initials?: string;
  /** Optional icon to feature instead of initials (e.g. GroupsIcon for groups). */
  icon?: ComponentType<SvgIconProps>;
  /** Primary line — the entity's name. */
  primary: ReactNode;
  /** Secondary line — usually code/email/etc. Monospace by default. */
  secondary?: ReactNode;
  /** Render secondary in monospace (default true — codes/IDs). */
  monoSecondary?: boolean;
  /** Avatar tile shape — round for people, square-rounded for things. */
  shape?: "circle" | "square";
  /** Override the tile color (defaults to brand green). */
  tone?: "primary" | "neutral";
}

/**
 * Standard "thing with a name and a subtitle" cell. Used by every list page
 * that needs an identity column (Users, Farmers, Groups, Vouchers, Dealers).
 *
 * Key alignment detail: the tile is `mt: 0.25` and the text stack uses
 * tight line-heights, so the tile visually anchors to the FIRST line of
 * text rather than the geometric center of the two-line stack. This is
 * what makes multi-line identity cells stop drifting.
 */
export default function IdentityCell({
  initials,
  icon: Icon,
  primary,
  secondary,
  monoSecondary = true,
  shape = "circle",
  tone = "primary",
}: IdentityCellProps) {
  const bg = tone === "primary" ? "rgba(46,125,32,0.12)" : "rgba(28,43,31,0.08)";
  const fg = tone === "primary" ? "primary.dark" : "text.secondary";

  return (
    <Stack
      direction="row"
      spacing={1.25}
      alignItems="flex-start"
      sx={{ minWidth: 0, width: "100%" }}
    >
      <Box
        sx={{
          width: 32,
          height: 32,
          flexShrink: 0,
          borderRadius: shape === "circle" ? "50%" : 1.25,
          bgcolor: bg,
          color: fg,
          display: "grid",
          placeItems: "center",
          fontSize: 11,
          fontWeight: 700,
          lineHeight: 1,
          mt: 0.25,
        }}
      >
        {Icon ? <Icon sx={{ fontSize: 17 }} /> : initials}
      </Box>
      <Box sx={{ minWidth: 0, lineHeight: 1.3, py: 0.25 }}>
        <Typography
          sx={{
            fontSize: 13.5,
            fontWeight: 600,
            color: "text.primary",
            overflow: "hidden",
            textOverflow: "ellipsis",
            whiteSpace: "nowrap",
            lineHeight: 1.3,
          }}
        >
          {primary}
        </Typography>
        {secondary !== undefined && secondary !== null && secondary !== "" && (
          <Typography
            sx={{
              fontSize: 11.5,
              color: "text.secondary",
              fontFamily: monoSecondary ? "monospace" : undefined,
              overflow: "hidden",
              textOverflow: "ellipsis",
              whiteSpace: "nowrap",
              lineHeight: 1.3,
              mt: 0.125,
            }}
          >
            {secondary}
          </Typography>
        )}
      </Box>
    </Stack>
  );
}
