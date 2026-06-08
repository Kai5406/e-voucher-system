import { useState } from "react";
import { Button, CircularProgress } from "@mui/material";
import DownloadIcon from "@mui/icons-material/esm/Download";
import { useToast } from "../../lib/toast";

interface ExportButtonProps {
  /** Triggers the actual download — typically calls an `exportXCsv()` API helper. */
  onExport: () => Promise<void>;
  /** Optional success message shown via toast. */
  successMessage?: string;
  label?: string;
}

/**
 * "Export CSV" button used in list toolbars. Shows a spinner while the
 * download streams, toasts on success/failure, and keeps the button width
 * stable so the toolbar layout doesn't shift mid-download.
 */
export default function ExportButton({
  onExport,
  successMessage = "Export ready.",
  label = "Export CSV",
}: ExportButtonProps) {
  const toast = useToast();
  const [busy, setBusy] = useState(false);

  const run = async () => {
    setBusy(true);
    try {
      await onExport();
      toast.success(successMessage);
    } catch {
      toast.error("Export failed. Please try again.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <Button
      variant="outlined"
      size="small"
      color="inherit"
      startIcon={
        busy ? <CircularProgress size={12} thickness={5} /> : <DownloadIcon sx={{ fontSize: 14 }} />
      }
      disabled={busy}
      onClick={() => void run()}
      sx={{ fontSize: 12.5, minWidth: 124, borderColor: "divider" }}
    >
      {busy ? "Preparing…" : label}
    </Button>
  );
}
