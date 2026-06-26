import { useState, type ReactNode } from "react";
import {
  Box,
  Chip,
  CircularProgress,
  Collapse,
  IconButton,
  Stack,
  Tooltip,
  Typography,
} from "@mui/material";
import ExpandMoreIcon from "@mui/icons-material/esm/ExpandMore";
import ArrowForwardIcon from "@mui/icons-material/esm/ArrowForward";
import { ACTION_LABEL, ACTION_TONE } from "../labels";
import type { AuditEvent, AuditFieldChange } from "../types";

function relative(iso: string | null): string {
  if (!iso) return "—";
  const d = new Date(iso);
  const diff = (Date.now() - d.getTime()) / 1000;
  if (diff < 60) return "just now";
  if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
  if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
  if (diff < 604800) return `${Math.floor(diff / 86400)}d ago`;
  return d.toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" });
}

function full(iso: string | null): string {
  if (!iso) return "";
  return new Date(iso).toLocaleString();
}

function formatValue(v: unknown): string {
  if (v === null || v === undefined) return "—";
  if (typeof v === "string") return v === "" ? "—" : v;
  if (typeof v === "number" || typeof v === "boolean") return String(v);
  return JSON.stringify(v);
}

/**
 * Render Stakeholder's "Old Value → New Value" table for the changed-field
 * block. One row per field; quiet enough to sit inside the timeline.
 */
function renderChanges(changes: Record<string, AuditFieldChange>): ReactNode {
  const entries = Object.entries(changes);
  if (entries.length === 0) return null;

  return (
    <Box
      sx={{
        mt: 0.75,
        borderRadius: 1.25,
        border: 1,
        borderColor: "divider",
        bgcolor: "rgba(0,110,182,0.04)",
        overflow: "hidden",
      }}
    >
      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: "120px 1fr 16px 1fr",
          alignItems: "center",
          gap: 0.75,
          px: 1.25,
          py: 0.5,
          borderBottom: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          fontSize: 10.5,
          textTransform: "uppercase",
          letterSpacing: 0.6,
          fontWeight: 700,
          color: "text.secondary",
        }}
      >
        <Box>Field</Box>
        <Box>Old value</Box>
        <Box />
        <Box>New value</Box>
      </Box>
      {entries.map(([field, change]) => (
        <Box
          key={field}
          sx={{
            display: "grid",
            gridTemplateColumns: "120px 1fr 16px 1fr",
            alignItems: "center",
            gap: 0.75,
            px: 1.25,
            py: 0.5,
            fontSize: 12,
            borderBottom: 1,
            borderColor: "divider",
            "&:last-of-type": { borderBottom: 0 },
          }}
        >
          <Typography sx={{ fontSize: 11.5, fontWeight: 600, color: "text.primary" }}>
            {field}
          </Typography>
          <Typography
            sx={{
              fontSize: 12,
              fontFamily: "monospace",
              color: "text.secondary",
              textDecoration: "line-through",
              wordBreak: "break-word",
            }}
          >
            {formatValue(change.old)}
          </Typography>
          <ArrowForwardIcon sx={{ fontSize: 12, color: "text.disabled" }} />
          <Typography
            sx={{
              fontSize: 12,
              fontFamily: "monospace",
              fontWeight: 600,
              color: "primary.dark",
              wordBreak: "break-word",
            }}
          >
            {formatValue(change.new)}
          </Typography>
        </Box>
      ))}
    </Box>
  );
}

function renderMetaChips(meta: Record<string, unknown> | null): ReactNode {
  if (!meta) return null;
  const entries = Object.entries(meta).filter(([k]) => k !== "changes");
  if (entries.length === 0) return null;

  return (
    <Stack direction="row" sx={{ flexWrap: "wrap", gap: 0.5, mt: 0.5 }}>
      {entries.map(([k, v]) => (
        <Chip
          key={k}
          size="small"
          variant="outlined"
          label={
            <Box component="span" sx={{ fontSize: 11 }}>
              <Box component="span" sx={{ color: "text.disabled" }}>{k}:</Box>{" "}
              <Box component="span" sx={{ fontWeight: 600 }}>
                {typeof v === "string" ? v : JSON.stringify(v)}
              </Box>
            </Box>
          }
          sx={{ height: 20, "& .MuiChip-label": { px: 0.75 } }}
        />
      ))}
    </Stack>
  );
}

interface ActivityFeedProps {
  events: AuditEvent[] | null;
  loading?: boolean;
  emptyMessage?: string;
  /** When true, render the actor + subject side by side; default is just actor */
  showSubject?: boolean;
}

/**
 * Vertical activity timeline. One row per audit event with a tinted dot,
 * action label, actor + role, outcome chip, optional diff table, meta chips,
 * and an expandable source-information panel (IP, session, user agent).
 */
export default function ActivityFeed({
  events,
  loading,
  emptyMessage = "No activity recorded yet.",
  showSubject = false,
}: ActivityFeedProps) {
  if (loading && !events) {
    return (
      <Box sx={{ py: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress size={20} />
      </Box>
    );
  }

  if (!events || events.length === 0) {
    return (
      <Typography sx={{ fontSize: 13, color: "text.disabled", textAlign: "center", py: 4 }}>
        {emptyMessage}
      </Typography>
    );
  }

  return (
    <Stack spacing={0} sx={{ position: "relative" }}>
      <Box
        aria-hidden
        sx={{
          position: "absolute",
          left: 9,
          top: 8,
          bottom: 8,
          width: 1,
          bgcolor: "divider",
        }}
      />
      {events.map((event) => (
        <ActivityRow key={event.id} event={event} showSubject={showSubject} />
      ))}
    </Stack>
  );
}

function ActivityRow({ event, showSubject }: { event: AuditEvent; showSubject: boolean }) {
  const [open, setOpen] = useState(false);
  const failed = event.outcome === "failure";
  const baseTone = ACTION_TONE[event.action] ?? "default";
  // A failed event always reads red regardless of its base tone (sign-in
  // failures, password-change failures…). Colour palette matches the audit
  // table and stat strip: success = green, primary = UNDP blue, warning = maize.
  const tone = failed ? "error" : baseTone;
  const dotColor =
    tone === "success" ? "#2e7d32"
    : tone === "error" ? "#c62828"
    : tone === "warning" ? "#f9a825"
    : tone === "primary" ? "#006eb6"
    : "#9e9e9e";

  // Runtime guard — the TS type narrows changes to a Record, but `meta` is
  // `unknown` underneath; a malformed row should not blow up the feed.
  const changes =
    event.meta?.changes && typeof event.meta.changes === "object" && !Array.isArray(event.meta.changes)
      ? (event.meta.changes as Record<string, AuditFieldChange>)
      : null;
  const hasSource = Boolean(event.ip || event.user_agent || event.session_id);

  return (
    <Stack direction="row" gap={1.5} sx={{ position: "relative", pl: 0, py: 1.25 }}>
      <Box
        sx={{
          width: 19,
          height: 19,
          borderRadius: "50%",
          bgcolor: "background.paper",
          border: 2,
          borderColor: dotColor,
          flexShrink: 0,
          mt: 0.25,
          zIndex: 1,
        }}
      />
      <Box sx={{ flex: 1, minWidth: 0 }}>
        <Stack
          direction="row"
          alignItems="center"
          justifyContent="space-between"
          gap={1}
          sx={{ flexWrap: "wrap" }}
        >
          <Stack direction="row" alignItems="center" gap={0.75} sx={{ minWidth: 0 }}>
            <Typography sx={{ fontSize: 13, fontWeight: 600, color: "text.primary" }}>
              {ACTION_LABEL[event.action] ?? event.action}
            </Typography>
            {failed && (
              <Chip
                size="small"
                color="error"
                label="Failed"
                sx={{ height: 18, fontSize: 10, fontWeight: 700, "& .MuiChip-label": { px: 0.75 } }}
              />
            )}
            {event.module && (
              <Chip
                size="small"
                variant="outlined"
                label={event.module}
                sx={{ height: 18, fontSize: 10, fontWeight: 600, color: "text.secondary", "& .MuiChip-label": { px: 0.75 } }}
              />
            )}
          </Stack>
          <Tooltip title={full(event.created_at)} placement="left">
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", whiteSpace: "nowrap" }}>
              {relative(event.created_at)}
            </Typography>
          </Tooltip>
        </Stack>
        <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.25 }}>
          {event.actor ? (
            <>
              by <Box component="span" sx={{ fontWeight: 600, color: "text.primary" }}>{event.actor.name}</Box>
              {event.actor.role && (
                <>
                  {" "}
                  <Box
                    component="span"
                    sx={{
                      fontSize: 10,
                      fontWeight: 700,
                      textTransform: "uppercase",
                      letterSpacing: 0.5,
                      color: "text.disabled",
                      ml: 0.25,
                    }}
                  >
                    [{event.actor.role}]
                  </Box>
                </>
              )}
            </>
          ) : (
            <Box component="span">system</Box>
          )}
          {showSubject && event.subject_label && (
            <>
              {" · "}
              <Box component="span" sx={{ color: "text.disabled" }}>{event.subject_type}</Box>
              {" "}
              <Box component="span" sx={{ fontWeight: 600 }}>{event.subject_label}</Box>
            </>
          )}
        </Typography>
        {changes && renderChanges(changes)}
        {renderMetaChips(event.meta)}
        {hasSource && (
          <Box sx={{ mt: 0.5 }}>
            <IconButton
              size="small"
              onClick={() => setOpen((v) => !v)}
              sx={{
                fontSize: 11,
                color: "text.secondary",
                gap: 0.25,
                p: 0.25,
                borderRadius: 0.75,
              }}
            >
              <ExpandMoreIcon
                sx={{
                  fontSize: 14,
                  transition: "transform .15s ease",
                  transform: open ? "rotate(180deg)" : "rotate(0deg)",
                }}
              />
              <Typography sx={{ fontSize: 11 }}>
                {open ? "Hide source" : "Source"}
              </Typography>
            </IconButton>
            <Collapse in={open} unmountOnExit>
              <Stack
                direction="row"
                gap={0.5}
                sx={{ flexWrap: "wrap", mt: 0.5, fontSize: 11 }}
              >
                {event.ip && (
                  <SourceChip label="IP" value={event.ip} />
                )}
                {event.session_id && (
                  <SourceChip label="Session" value={event.session_id} />
                )}
                {event.user_agent && (
                  <SourceChip label="UA" value={event.user_agent} long />
                )}
              </Stack>
            </Collapse>
          </Box>
        )}
      </Box>
    </Stack>
  );
}

function SourceChip({ label, value, long }: { label: string; value: string; long?: boolean }) {
  return (
    <Chip
      size="small"
      variant="outlined"
      label={
        <Box
          component="span"
          sx={{
            fontSize: 10.5,
            fontFamily: "monospace",
            maxWidth: long ? 380 : 220,
            overflow: "hidden",
            textOverflow: "ellipsis",
            whiteSpace: "nowrap",
            display: "inline-block",
            verticalAlign: "middle",
          }}
        >
          <Box component="span" sx={{ color: "text.disabled" }}>{label}:</Box>{" "}
          {value}
        </Box>
      }
      sx={{ height: 20, "& .MuiChip-label": { px: 0.75 } }}
    />
  );
}
