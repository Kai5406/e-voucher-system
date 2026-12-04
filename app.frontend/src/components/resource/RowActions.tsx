import { Fragment, useState, type MouseEvent } from "react";
import { useNavigate } from "react-router-dom";
import { Box, IconButton, Link, Menu, MenuItem, Stack, Tooltip } from "@mui/material";
import MoreHorizIcon from "@mui/icons-material/esm/MoreHoriz";

export interface RowAction {
  /** Internal key. */
  key: string;
  /** Visible label, e.g. "View", "Edit", "Delete". */
  label: string;
  /**
   * Where the action goes. A real link: ctrl-click, middle-click or "open in
   * new tab" opens it beside the list, and the list keeps its filters.
   */
  to?: string;
  /** Click handler, for actions that are not a page (delete, a dialog). */
  onClick?: () => void;
  /** Visual tone. `default` = primary tinted, `danger` = error tinted. */
  tone?: "default" | "danger";
  /** Hide this action entirely (e.g. when the user lacks the permission). */
  hidden?: boolean;
  /** Disable but still render — greyed out. */
  disabled?: boolean;
}

interface RowActionsProps {
  actions: RowAction[];
  /**
   * How many actions show as links. The rest fold into a "More" menu, so a
   * row with six actions keeps a narrow column. Default 3.
   */
  inline?: number;
}

/**
 * Filament-style inline text actions: "View · Edit · Delete".
 *
 * Hidden actions are dropped before render so the dot separators don't leave
 * lonely orphans. Stops propagation so the host row's onClick (if any) doesn't
 * fire when an action is tapped.
 */
export default function RowActions({ actions, inline = 3 }: RowActionsProps) {
  const navigate = useNavigate();
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const all = actions.filter((action) => !action.hidden);
  if (all.length === 0) return null;
  // Folding one action into a menu saves nothing; fold two or more.
  const split = all.length > inline + 1 ? inline : all.length;
  const visible = all.slice(0, split);
  const folded = all.slice(split);

  const handle = (event: MouseEvent<HTMLAnchorElement>, action: RowAction) => {
    event.stopPropagation();
    // A modified click on a link is the browser's: a new tab or window.
    if (action.to && !action.disabled && (event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0)) {
      return;
    }
    event.preventDefault();
    if (action.disabled) return;
    if (action.to) navigate(action.to);
    else action.onClick?.();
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
            href={action.to && !action.disabled ? action.to : "#"}
            underline="none"
            onClick={(event) => handle(event, action)}
            onAuxClick={(event) => event.stopPropagation()}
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
      {folded.length > 0 && (
        <>
          <Tooltip title="More actions">
            <IconButton
              size="small"
              aria-label="More actions"
              aria-haspopup="menu"
              onClick={(event) => {
                event.stopPropagation();
                setAnchor(event.currentTarget);
              }}
              sx={{ ml: 0.5, width: 26, height: 26, color: "text.secondary" }}
            >
              <MoreHorizIcon sx={{ fontSize: 18 }} />
            </IconButton>
          </Tooltip>
          <Menu
            anchorEl={anchor}
            open={Boolean(anchor)}
            onClose={() => setAnchor(null)}
            onClick={(event) => event.stopPropagation()}
            anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
            transformOrigin={{ vertical: "top", horizontal: "right" }}
          >
            {folded.map((action) => (
              <MenuItem
                key={action.key}
                dense
                disabled={action.disabled}
                onClick={() => {
                  setAnchor(null);
                  if (action.to) navigate(action.to);
                  else action.onClick?.();
                }}
                sx={{ fontSize: 13, fontWeight: 600, color: action.tone === "danger" ? "error.main" : "text.primary" }}
              >
                {action.label}
              </MenuItem>
            ))}
          </Menu>
        </>
      )}
    </Stack>
  );
}
