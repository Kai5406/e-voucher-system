import { Fragment, type MouseEvent } from "react";
import { Box, Link, Stack } from "@mui/material";

export interface RowAction {
  /** Internal key. */
  key: string;
  /** Visible label, e.g. "View", "Edit", "Delete". */
  label: string;
  /** Click handler. Stops propagation so the row isn't selected. */
  onClick: () => void;
  /** Visual tone. `default` = primary tinted, `danger` = error tinted. */
  tone?: "default" | "danger";
  /** Hide this action entirely (e.g. when the user lacks the permission). */
  hidden?: boolean;
  /** Disable but still render — greyed out. */
  disabled?: boolean;
}

interface RowActionsProps {
  actions: RowAction[];
}

/**
 * Filament-style inline text actions: "View · Edit · Delete".
 *
 * Hidden actions are dropped before render so the dot separators don't leave
 * lonely orphans. Stops propagation so the host row's onClick (if any) doesn't
 * fire when an action is tapped.
 */
export default function RowActions({ actions }: RowActionsProps) {
  const visible = actions.filter((action) => !action.hidden);
  if (visible.length === 0) return null;

  const handle = (event: MouseEvent<HTMLAnchorElement>, action: RowAction) => {
    event.stopPropagation();
    event.preventDefault();
    if (!action.disabled) action.onClick();
  };

  return (
    <Stack
      direction="row"
      spacing={0}
      alignItems="center"
      sx={{ height: "100%", lineHeight: 1 }}
    >
      {visible.map((action, index) => (
        <Fragment key={action.key}>
          {index > 0 && (
            <Box
              aria-hidden
              sx={{
                mx: 0.75,
                fontSize: 11,
                color: "text.disabled",
                lineHeight: 1,
                userSelect: "none",
              }}
            >
              ·
            </Box>
          )}
          <Link
            component="a"
            href="#"
            underline="none"
            onClick={(event) => handle(event, action)}
            sx={{
              fontFamily: '"Manrope", sans-serif',
              fontSize: 12,
              fontWeight: 600,
              letterSpacing: 0.15,
              cursor: action.disabled ? "not-allowed" : "pointer",
              color: action.disabled
                ? "text.disabled"
                : action.tone === "danger"
                  ? "error.main"
                  : "primary.main",
              opacity: action.disabled ? 0.55 : 1,
              transition: "color .12s ease, opacity .12s ease",
              "&:hover": action.disabled
                ? undefined
                : {
                    color: action.tone === "danger" ? "error.dark" : "primary.dark",
                    textDecoration: "underline",
                    textDecorationThickness: "1px",
                    textUnderlineOffset: "3px",
                  },
              "&:focus-visible": {
                outline: "2px solid",
                outlineColor: action.tone === "danger" ? "error.light" : "primary.light",
                outlineOffset: 2,
                borderRadius: 2,
              },
            }}
          >
            {action.label}
          </Link>
        </Fragment>
      ))}
    </Stack>
  );
}
