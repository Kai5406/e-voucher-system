import type { ReactNode } from "react";
import { Box, Chip, CircularProgress, Stack, Tooltip, Typography } from "@mui/material";
import type { AuditEvent } from "../types";

const ACTION_LABEL: Record<string, string> = {
  "farmer.registered": "Farmer registered",
  "farmer.updated": "Farmer details updated",
  "farmer.deleted": "Farmer deleted",
  "farmer.validation_changed": "Validation status changed",
  "voucher.allocated": "Voucher allocated",
  "voucher.cancelled": "Voucher cancelled",
  "voucher.deleted": "Voucher deleted",
  "role.created": "Role created",
  "role.renamed": "Role renamed",
  "role.deleted": "Role deleted",
  "role.module_level_set": "Module access changed",
  "role.permission_toggled": "Permission toggled",
};

const ACTION_TONE: Record<string, "default" | "primary" | "success" | "warning" | "error"> = {
  "farmer.registered": "success",
  "farmer.deleted": "error",
  "farmer.validation_changed": "primary",
  "voucher.allocated": "success",
  "voucher.cancelled": "warning",
  "voucher.deleted": "error",
  "role.created": "success",
  "role.deleted": "error",
  "role.renamed": "primary",
  "role.module_level_set": "primary",
  "role.permission_toggled": "primary",
};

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

function renderMeta(meta: Record<string, unknown> | null): ReactNode {
  if (!meta) return null;
  const entries = Object.entries(meta);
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
 * action label, actor, meta chips, and a relative timestamp.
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
      {events.map((event) => {
        const tone = ACTION_TONE[event.action] ?? "default";
        const dotColor =
          tone === "success" ? "#2e7d32"
          : tone === "error" ? "#c62828"
          : tone === "warning" ? "#f9a825"
          : tone === "primary" ? "#1565c0"
          : "#9e9e9e";

        return (
          <Stack
            key={event.id}
            direction="row"
            gap={1.5}
            sx={{ position: "relative", pl: 0, py: 1.25 }}
          >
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
              <Stack direction="row" alignItems="baseline" justifyContent="space-between" gap={1}>
                <Typography sx={{ fontSize: 13, fontWeight: 600, color: "text.primary" }}>
                  {ACTION_LABEL[event.action] ?? event.action}
                </Typography>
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
              {renderMeta(event.meta)}
            </Box>
          </Stack>
        );
      })}
    </Stack>
  );
}
