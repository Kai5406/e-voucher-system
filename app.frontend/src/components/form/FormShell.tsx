import type { ReactNode } from "react";
import { Alert, Box, Button, CircularProgress, Stack } from "@mui/material";

interface FormShellProps {
  /** Form element (use `component="form"` + onSubmit upstream). */
  children: ReactNode;
  /** Right-rail content — preview cards, tips, related info. Optional. */
  sidebar?: ReactNode;
  /** Top-of-form banner (e.g. server-side 500 error). */
  banner?: ReactNode | null;
  /** Submit button label ("Save changes" / "Create user"). */
  submitLabel: string;
  /** Cancel handler — usually `navigate(-1)` or `navigate(parent)`. */
  onCancel: () => void;
  /** Disable submit while saving; spinner shown next to label. */
  submitting: boolean;
  /** Optional: lock submit when the form has no real changes / invalid. */
  submitDisabled?: boolean;
  /** Optional eyebrow on the action bar (e.g. "Unsaved changes"). */
  bannerHint?: ReactNode;
}

/**
 * Premium form shell — sets up the two-column main+sidebar layout, a footer
 * with the primary action, optional top banner for server errors, and an
 * optional contextual eyebrow on the action bar.
 *
 * Used by every resource form so they all read with the same rhythm. The
 * form `<Box component="form" onSubmit={...}>` is rendered upstream and
 * passed in as `children` — the shell stays presentational.
 */
export default function FormShell({
  children,
  sidebar,
  banner,
  submitLabel,
  onCancel,
  submitting,
  submitDisabled,
  bannerHint,
}: FormShellProps) {
  const hasSidebar = Boolean(sidebar);

  return (
    <>
      {banner && (typeof banner === "string" ? <Alert severity="error" sx={{ mb: 2 }}>{banner}</Alert> : <Box sx={{ mb: 2 }}>{banner}</Box>)}

      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: hasSidebar
            ? { xs: "1fr", lg: "minmax(0, 1fr) 320px" }
            : "minmax(0, 1fr)",
          gap: { xs: 2, lg: 3 },
          alignItems: "start",
        }}
      >
        <Box sx={{ minWidth: 0 }}>
          <Stack spacing={2.25}>{children}</Stack>
        </Box>

        {hasSidebar && (
          <Box
            sx={{
              minWidth: 0,
              position: { lg: "sticky" },
              top: { lg: 96 },
            }}
          >
            <Stack spacing={2}>{sidebar}</Stack>
          </Box>
        )}
      </Box>

      {/* Action bar */}
      <Box
        sx={{
          mt: 3,
          p: 2,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          display: "flex",
          alignItems: "center",
          gap: 1.5,
          flexWrap: "wrap",
          position: "sticky",
          bottom: 16,
          boxShadow: "0 10px 24px rgba(15, 23, 42, 0.06)",
          zIndex: 2,
        }}
      >
        {bannerHint && (
          <Box sx={{ fontSize: 12, color: "text.secondary", fontWeight: 600 }}>{bannerHint}</Box>
        )}
        <Box sx={{ flex: 1 }} />
        <Button
          type="button"
          variant="text"
          color="inherit"
          onClick={onCancel}
          disabled={submitting}
          sx={{ fontWeight: 600 }}
        >
          Cancel
        </Button>
        <Button
          type="submit"
          variant="contained"
          color="primary"
          disabled={submitting || submitDisabled}
          startIcon={submitting ? <CircularProgress size={14} color="inherit" /> : undefined}
          sx={{ fontWeight: 700, minWidth: 160 }}
        >
          {submitting ? "Saving…" : submitLabel}
        </Button>
      </Box>
    </>
  );
}
