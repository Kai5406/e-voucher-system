import { useState, type ComponentType, type ReactNode } from "react";
import {
  Alert,
  Box,
  Button,
  ButtonBase,
  Chip,
  Divider,
  Drawer,
  IconButton,
  Snackbar,
  Stack,
  Tooltip,
  Typography,
  useMediaQuery,
  useTheme,
  type SvgIconProps,
} from "@mui/material";
import CloseIcon from "@mui/icons-material/esm/Close";
import ArrowForwardIcon from "@mui/icons-material/esm/ArrowForward";
import PersonIcon from "@mui/icons-material/esm/Person";
import VisibilityIcon from "@mui/icons-material/esm/Visibility";
import RouterIcon from "@mui/icons-material/esm/Router";
import KeyIcon from "@mui/icons-material/esm/Key";
import LayersIcon from "@mui/icons-material/esm/Layers";
import EventNoteIcon from "@mui/icons-material/esm/EventNote";
import DataObjectIcon from "@mui/icons-material/esm/DataObject";
import ErrorOutlineIcon from "@mui/icons-material/esm/ErrorOutline";
import ContentCopyIcon from "@mui/icons-material/esm/ContentCopy";
import { ROLE_TONE, actionLabel, roleLabel } from "../labels";
import type { AuditEvent, AuditFieldChange } from "../types";

interface AuditEventDrawerProps {
  event: AuditEvent | null;
  onClose: () => void;
}

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((part) => part[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

function formatValue(v: unknown): string {
  if (v === null || v === undefined) return "—";
  if (typeof v === "string") return v === "" ? "—" : v;
  if (typeof v === "number" || typeof v === "boolean") return String(v);
  return JSON.stringify(v);
}

function fullTimestamp(iso: string | null): string {
  if (!iso) return "—";
  const d = new Date(iso);
  return d.toLocaleString(undefined, {
    weekday: "long",
    year: "numeric",
    month: "long",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    timeZoneName: "short",
  });
}

/**
 * Best-effort prose summary of the failure reason. The Auditor convention
 * is `meta.error`; we also tolerate `meta.message` / `meta.reason` / older
 * shapes so investigators always see SOMETHING readable on a failure row.
 */
function failureReason(meta: AuditEvent["meta"]): string | null {
  if (!meta) return null;
  for (const key of ["error", "error_message", "message", "reason"]) {
    const value = meta[key];
    if (typeof value === "string" && value.trim() !== "") return value;
  }
  return null;
}

/** snake_case_key → "Snake Case Key". */
function humaniseKey(key: string): string {
  return key
    .replace(/[_-]/g, " ")
    .replace(/\b\w/g, (c) => c.toUpperCase());
}

/**
 * Side drawer that exposes every field the stakeholder spec asks for in one
 * comprehensive view: date/time, actor + role + ID, action + module +
 * outcome, affected subject + reference, field-level diff, IP / session /
 * UA, and the raw meta blob behind a button for the deeply nested cases.
 *
 * Mirrors the row summary on the list table but with no truncation, plus
 * click-to-copy on every identifier — this is the "investigator" view.
 */
export default function AuditEventDrawer({ event, onClose }: AuditEventDrawerProps) {
  return (
    <Drawer
      anchor="right"
      open={Boolean(event)}
      onClose={onClose}
      PaperProps={{
        sx: {
          width: { xs: "100%", sm: 560, md: 640 },
          borderTopLeftRadius: 8,
          borderBottomLeftRadius: 8,
        },
      }}
    >
      {event && <DrawerBody event={event} onClose={onClose} />}
    </Drawer>
  );
}

function DrawerBody({ event, onClose }: { event: AuditEvent; onClose: () => void }) {
  const theme = useTheme();
  const isNarrow = useMediaQuery(theme.breakpoints.down("md"));
  const [copied, setCopied] = useState<string | null>(null);
  const [showRawJson, setShowRawJson] = useState(false);

  const copy = async (value: string, label: string) => {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(label);
    } catch {
      setCopied(null);
    }
  };

  const failed = event.outcome === "failure";
  const tone = failed ? "error" : "primary";
  const accent = tone === "error" ? "#c62828" : "#006eb6";

  // Runtime guard on meta.changes — TS narrows to Record but the underlying
  // value is `unknown`; a malformed DB row would crash the drawer otherwise.
  const changes =
    event.meta?.changes && typeof event.meta.changes === "object" && !Array.isArray(event.meta.changes)
      ? (event.meta.changes as Record<string, AuditFieldChange>)
      : null;

  const subjectId = event.subject_id;
  const otherMeta = event.meta
    ? Object.fromEntries(
        Object.entries(event.meta).filter(
          ([k, v]) => k !== "changes" && k !== "error" && v !== null && v !== "",
        ),
      )
    : {};
  const hasOtherMeta = Object.keys(otherMeta).length > 0;
  const reason = failed ? failureReason(event.meta) : null;
  const roleTone = event.actor?.role ? ROLE_TONE[event.actor.role] : null;

  return (
    <Stack sx={{ height: "100%" }}>
      {/* Header */}
      <Box
        sx={{
          px: 3,
          py: 2.25,
          borderBottom: 1,
          borderColor: "divider",
          bgcolor: failed ? "rgba(198,40,40,0.06)" : "rgba(0,110,182,0.05)",
        }}
      >
        <Stack direction="row" alignItems="flex-start" justifyContent="space-between" gap={1.5}>
          <Box sx={{ minWidth: 0 }}>
            <Typography
              sx={{
                fontSize: 10.5,
                fontWeight: 700,
                letterSpacing: 0.7,
                textTransform: "uppercase",
                color: accent,
                opacity: 0.85,
              }}
            >
              {event.module ?? "event"} · {fullTimestamp(event.created_at)}
            </Typography>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontSize: 19,
                fontWeight: 700,
                color: "text.primary",
                mt: 0.25,
                lineHeight: 1.2,
              }}
            >
              {actionLabel(event.action)}
            </Typography>
            <Stack direction="row" gap={0.75} sx={{ mt: 1, flexWrap: "wrap" }}>
              <Chip
                size="small"
                color={failed ? "error" : "success"}
                label={failed ? "Failure" : "Success"}
                sx={{ height: 22, fontSize: 11, fontWeight: 700 }}
              />
              <Chip
                size="small"
                variant="outlined"
                label={event.action}
                sx={{ height: 22, fontSize: 11, fontFamily: "monospace" }}
              />
            </Stack>
          </Box>
          <IconButton onClick={onClose} size="small" aria-label="Close audit detail">
            <CloseIcon sx={{ fontSize: 18 }} />
          </IconButton>
        </Stack>
      </Box>

      {/* Body */}
      <Box sx={{ flex: 1, overflowY: "auto", px: 3, py: 2.5 }}>
        {failed && reason && (
          <>
            <Section icon={ErrorOutlineIcon} title="Failure reason">
              <Alert
                severity="error"
                variant="outlined"
                sx={{ fontSize: 13, "& .MuiAlert-message": { py: 0.25 } }}
              >
                {reason}
              </Alert>
            </Section>
            <Divider sx={{ my: 2 }} />
          </>
        )}

        <Section icon={PersonIcon} title="Actor">
          {event.actor ? (
            <Stack direction="row" gap={1.5} alignItems="flex-start">
              <Box
                sx={{
                  width: 44,
                  height: 44,
                  borderRadius: "50%",
                  display: "grid",
                  placeItems: "center",
                  bgcolor: "rgba(0,110,182,0.12)",
                  color: "primary.dark",
                  fontSize: 14,
                  fontWeight: 700,
                  flexShrink: 0,
                }}
              >
                {initials(event.actor.name)}
              </Box>
              <Box sx={{ minWidth: 0, flex: 1 }}>
                <Stack direction="row" gap={0.75} alignItems="center" sx={{ flexWrap: "wrap" }}>
                  <Typography sx={{ fontSize: 14, fontWeight: 700 }}>{event.actor.name}</Typography>
                  {event.actor.role && (
                    <Tooltip title={`Role: ${roleLabel(event.actor.role)}`} placement="top">
                      <Chip
                        size="small"
                        label={roleLabel(event.actor.role)}
                        sx={{
                          height: 20,
                          fontSize: 10.5,
                          fontWeight: 700,
                          letterSpacing: 0.4,
                          bgcolor: roleTone?.bg ?? "rgba(0,0,0,0.05)",
                          color: roleTone?.fg ?? "text.secondary",
                          border: 1,
                          borderColor: roleTone?.border ?? "divider",
                          "& .MuiChip-label": { px: 0.75 },
                        }}
                      />
                    </Tooltip>
                  )}
                </Stack>
                {event.actor.email && (
                  <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.25 }}>
                    {event.actor.email}
                  </Typography>
                )}
                <CopyableId label="ID" value={event.actor.id} onCopy={copy} sx={{ mt: 0.5 }} />
              </Box>
            </Stack>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
              System (no user — anonymous or background process)
            </Typography>
          )}
        </Section>

        <Divider sx={{ my: 2 }} />

        <Section icon={VisibilityIcon} title="Affected record">
          {event.subject_label || subjectId ? (
            <Stack spacing={0.5}>
              <Stack direction="row" gap={0.75} alignItems="center" sx={{ flexWrap: "wrap" }}>
                {event.subject_type && (
                  <Chip
                    size="small"
                    variant="outlined"
                    label={event.subject_type}
                    sx={{ height: 20, fontSize: 10.5, fontWeight: 600 }}
                  />
                )}
                <Typography sx={{ fontSize: 14, fontWeight: 600 }}>
                  {event.subject_label ?? "—"}
                </Typography>
              </Stack>
              {subjectId && <CopyableId label="Reference" value={subjectId} onCopy={copy} />}
            </Stack>
          ) : (
            <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
              No affected record — this operation is not linked to a record (sign-in, export, …).
            </Typography>
          )}
        </Section>

        {changes && Object.keys(changes).length > 0 && (
          <>
            <Divider sx={{ my: 2 }} />
            <Section icon={LayersIcon} title="Field-level changes">
              {isNarrow ? (
                <StackedDiff changes={changes} />
              ) : (
                <TableDiff changes={changes} />
              )}
            </Section>
          </>
        )}

        <Divider sx={{ my: 2 }} />

        <Section icon={RouterIcon} title="Source">
          <Stack spacing={0.75}>
            <SourceRow icon={RouterIcon} label="IP address" value={event.ip} onCopy={copy} />
            <SourceRow icon={KeyIcon} label="Session ID" value={event.session_id} onCopy={copy} />
            <SourceRow icon={EventNoteIcon} label="User agent" value={event.user_agent} wrap />
          </Stack>
        </Section>

        {hasOtherMeta && (
          <>
            <Divider sx={{ my: 2 }} />
            <Section
              icon={DataObjectIcon}
              title="Additional context"
              action={
                <Button
                  size="small"
                  variant="text"
                  onClick={() => setShowRawJson((v) => !v)}
                  sx={{ fontSize: 11, color: "text.secondary" }}
                >
                  {showRawJson ? "Show formatted view" : "View raw JSON"}
                </Button>
              }
            >
              {showRawJson ? (
                <Box
                  sx={{
                    borderRadius: 1.5,
                    bgcolor: "rgba(15,23,42,0.04)",
                    border: 1,
                    borderColor: "divider",
                    px: 1.5,
                    py: 1,
                    maxHeight: 280,
                    overflowY: "auto",
                  }}
                >
                  <Box
                    component="pre"
                    sx={{
                      m: 0,
                      fontSize: 11.5,
                      fontFamily: "monospace",
                      whiteSpace: "pre-wrap",
                      wordBreak: "break-word",
                    }}
                  >
                    {JSON.stringify(otherMeta, null, 2)}
                  </Box>
                </Box>
              ) : (
                <Stack
                  spacing={0}
                  sx={{
                    borderRadius: 1.5,
                    border: 1,
                    borderColor: "divider",
                    overflow: "hidden",
                  }}
                >
                  {Object.entries(otherMeta).map(([k, v], idx, arr) => (
                    <Stack
                      key={k}
                      direction="row"
                      gap={1}
                      alignItems="flex-start"
                      sx={{
                        px: 1.5,
                        py: 0.75,
                        borderBottom: idx === arr.length - 1 ? 0 : 1,
                        borderColor: "divider",
                      }}
                    >
                      <Typography
                        sx={{ fontSize: 11.5, color: "text.disabled", width: 140, flexShrink: 0 }}
                      >
                        {humaniseKey(k)}
                      </Typography>
                      <Typography
                        sx={{
                          fontSize: 12,
                          fontFamily:
                            typeof v === "string" || typeof v === "number" ? "monospace" : undefined,
                          wordBreak: "break-word",
                          flex: 1,
                        }}
                      >
                        {formatValue(v)}
                      </Typography>
                    </Stack>
                  ))}
                </Stack>
              )}
            </Section>
          </>
        )}

        <Box sx={{ mt: 3 }}>
          <CopyableId label="Event ID" value={event.id} onCopy={copy} dim />
        </Box>
      </Box>

      <Snackbar
        open={Boolean(copied)}
        autoHideDuration={2000}
        onClose={() => setCopied(null)}
        message={copied ? `${copied} copied` : ""}
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
      />
    </Stack>
  );
}

function Section({
  icon: Icon,
  title,
  action,
  children,
}: {
  icon: ComponentType<SvgIconProps>;
  title: string;
  action?: ReactNode;
  children: ReactNode;
}) {
  return (
    <Box>
      <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 1 }}>
        <Stack direction="row" gap={0.75} alignItems="center">
          <Icon sx={{ fontSize: 14, color: "text.disabled" }} />
          <Typography
            sx={{
              fontSize: 10.5,
              fontWeight: 700,
              letterSpacing: 0.7,
              textTransform: "uppercase",
              color: "text.secondary",
            }}
          >
            {title}
          </Typography>
        </Stack>
        {action}
      </Stack>
      {children}
    </Box>
  );
}

function SourceRow({
  icon: Icon,
  label,
  value,
  wrap,
  onCopy,
}: {
  icon: ComponentType<SvgIconProps>;
  label: string;
  value: string | null;
  wrap?: boolean;
  onCopy?: (value: string, label: string) => void;
}) {
  const canCopy = Boolean(value && onCopy);
  return (
    <Stack direction="row" gap={1} alignItems="flex-start">
      <Icon sx={{ fontSize: 14, color: "text.disabled", mt: 0.375 }} aria-hidden />
      <Typography
        sx={{ fontSize: 11.5, color: "text.disabled", width: 90, flexShrink: 0, mt: 0.125 }}
      >
        {label}
      </Typography>
      {canCopy ? (
        <Tooltip title="Click to copy">
          <ButtonBase
            onClick={() => onCopy?.(value!, label)}
            sx={{
              fontSize: 12,
              fontFamily: "monospace",
              color: "text.primary",
              wordBreak: wrap ? "break-word" : "break-all",
              flex: 1,
              textAlign: "left",
              borderRadius: 0.75,
              px: 0.5,
              py: 0.25,
              transition: "background-color .12s ease",
              "&:hover": { bgcolor: "rgba(0,110,182,0.06)" },
            }}
          >
            {value}
          </ButtonBase>
        </Tooltip>
      ) : (
        <Typography
          sx={{
            fontSize: 12,
            fontFamily: "monospace",
            color: value ? "text.primary" : "text.disabled",
            wordBreak: wrap ? "break-word" : "break-all",
            flex: 1,
          }}
        >
          {value ?? "—"}
        </Typography>
      )}
    </Stack>
  );
}

function CopyableId({
  label,
  value,
  onCopy,
  dim,
  sx,
}: {
  label: string;
  value: string;
  onCopy: (value: string, label: string) => void;
  dim?: boolean;
  sx?: object;
}) {
  return (
    <Tooltip title="Click to copy">
      <ButtonBase
        onClick={() => onCopy(value, label)}
        sx={{
          display: "inline-flex",
          alignItems: "center",
          gap: 0.5,
          borderRadius: 0.75,
          px: 0.5,
          py: 0.25,
          color: dim ? "text.disabled" : "text.secondary",
          fontSize: 11,
          fontFamily: "monospace",
          wordBreak: "break-all",
          maxWidth: "100%",
          "&:hover": { bgcolor: "rgba(0,110,182,0.06)" },
          ...sx,
        }}
      >
        <Box component="span" sx={{ color: "text.disabled" }}>{label}:</Box>
        <Box component="span">{value}</Box>
        <ContentCopyIcon sx={{ fontSize: 11, color: "text.disabled", ml: 0.25 }} aria-hidden />
      </ButtonBase>
    </Tooltip>
  );
}

/** Wide-screen diff: four-column table (field, old, →, new). */
function TableDiff({ changes }: { changes: Record<string, AuditFieldChange> }) {
  return (
    <Box sx={{ borderRadius: 1.5, border: 1, borderColor: "divider", overflow: "hidden" }}>
      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: "1fr 1.4fr 16px 1.4fr",
          alignItems: "center",
          gap: 1,
          px: 1.5,
          py: 0.75,
          bgcolor: "rgba(0,110,182,0.05)",
          borderBottom: 1,
          borderColor: "divider",
          fontSize: 10.5,
          fontWeight: 700,
          letterSpacing: 0.6,
          textTransform: "uppercase",
          color: "text.secondary",
        }}
      >
        <Box>Field</Box>
        <Box>Old value</Box>
        <Box />
        <Box>New value</Box>
      </Box>
      {Object.entries(changes).map(([field, change]) => (
        <Box
          key={field}
          sx={{
            display: "grid",
            gridTemplateColumns: "1fr 1.4fr 16px 1.4fr",
            alignItems: "center",
            gap: 1,
            px: 1.5,
            py: 0.75,
            borderBottom: 1,
            borderColor: "divider",
            "&:last-of-type": { borderBottom: 0 },
          }}
        >
          <Typography sx={{ fontSize: 12, fontWeight: 600 }}>{field}</Typography>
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
          <ArrowForwardIcon
            sx={{ fontSize: 12, color: "text.disabled" }}
            role="img"
            aria-label="changed to"
          />
          <Typography
            sx={{
              fontSize: 12,
              fontFamily: "monospace",
              fontWeight: 700,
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

/** Narrow-screen diff: each change stacked field/old/new vertically. */
function StackedDiff({ changes }: { changes: Record<string, AuditFieldChange> }) {
  return (
    <Stack spacing={1.25}>
      {Object.entries(changes).map(([field, change]) => (
        <Box
          key={field}
          sx={{
            borderRadius: 1.5,
            border: 1,
            borderColor: "divider",
            overflow: "hidden",
          }}
        >
          <Typography
            sx={{
              px: 1.5,
              py: 0.5,
              bgcolor: "rgba(0,110,182,0.05)",
              borderBottom: 1,
              borderColor: "divider",
              fontSize: 10.5,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
            }}
          >
            {field}
          </Typography>
          <Stack
            spacing={0.5}
            sx={{ px: 1.5, py: 0.75, bgcolor: "background.paper" }}
          >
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
            <Stack direction="row" gap={0.5} alignItems="flex-start">
              <ArrowForwardIcon
                sx={{ fontSize: 12, color: "text.disabled", mt: 0.25 }}
                role="img"
                aria-label="changed to"
              />
              <Typography
                sx={{
                  fontSize: 12,
                  fontFamily: "monospace",
                  fontWeight: 700,
                  color: "primary.dark",
                  wordBreak: "break-word",
                }}
              >
                {formatValue(change.new)}
              </Typography>
            </Stack>
          </Stack>
        </Box>
      ))}
    </Stack>
  );
}
