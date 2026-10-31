import { useState } from "react";
import Alert from "@mui/material/Alert";
import AlertTitle from "@mui/material/AlertTitle";
import Button from "@mui/material/Button";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import MenuItem from "@mui/material/MenuItem";
import Stack from "@mui/material/Stack";
import Table from "@mui/material/Table";
import TableBody from "@mui/material/TableBody";
import TableCell from "@mui/material/TableCell";
import TableHead from "@mui/material/TableHead";
import TableRow from "@mui/material/TableRow";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import { useToast } from "../../../lib/toast";
import { generateNumbers } from "../api";
import type { GenerationResult } from "../types";

interface Props {
  open: boolean;
  fosAwaiting: string[];
  onClose: () => void;
  onDone: () => void;
}

/**
 * Put sequential numbers onto roster lines.
 *
 * Dry run first, and the button that writes does not appear until a dry run
 * has been seen — the same shape as the roster import dialog, for the same
 * reason. These numbers go onto printed sheets, so the first time anybody
 * sees them should not be after they are already committed.
 */
export default function GenerateNumbersDialog({
  open,
  fosAwaiting,
  onClose,
  onDone,
}: Props) {
  const toast = useToast();
  const [foCode, setFoCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [preview, setPreview] = useState<GenerationResult[] | null>(null);

  const reset = () => {
    setPreview(null);
    setFoCode("");
  };

  const run = async (dryRun: boolean) => {
    setBusy(true);
    try {
      const result = await generateNumbers({
        fo_code: foCode || undefined,
        dry_run: dryRun,
      });

      if (dryRun) {
        setPreview(result.data);
      } else {
        toast.success(
          `${result.meta.numbered.toLocaleString()} numbers assigned across ${result.meta.fos} farmer organisation${result.meta.fos === 1 ? "" : "s"}.`,
        );
        reset();
        onDone();
      }
    } catch {
      toast.error("Unable to generate numbers.");
    } finally {
      setBusy(false);
    }
  };

  const totals = preview
    ? {
        numbered: preview.reduce((sum, row) => sum + row.numbered, 0),
        skipped: preview.reduce((sum, row) => sum + row.skipped, 0),
        problems: preview.flatMap((row) => row.problems),
      }
    : null;

  return (
    <Dialog
      open={open}
      onClose={busy ? undefined : onClose}
      maxWidth="md"
      fullWidth
    >
      <DialogTitle>Generate numbers for the beneficiary list</DialogTitle>
      <DialogContent>
        <Alert severity="info" sx={{ mb: 3 }}>
          <AlertTitle>A number here grants nothing</AlertTitle>
          It is a reference only. The line must still be verified against an
          enrolled beneficiary, and that beneficiary validated, before any
          voucher exists. A sheet of numbers is not a list of entitlements.
        </Alert>

        <TextField
          select
          label="Farmer organisation"
          fullWidth
          value={foCode}
          onChange={(event) => {
            setFoCode(event.target.value);
            setPreview(null);
          }}
          disabled={busy}
          helperText="Select 'All' to number every organisation awaiting numbers."
        >
          <MenuItem value="">All awaiting ({fosAwaiting.length})</MenuItem>
          {fosAwaiting.map((code) => (
            <MenuItem key={code} value={code}>
              {code}
            </MenuItem>
          ))}
        </TextField>

        {preview && totals && (
          <Stack spacing={2} sx={{ mt: 3 }}>
            <Typography variant="subtitle2">
              Dry run — no changes have been saved
            </Typography>

            <Typography variant="body2">
              {totals.numbered.toLocaleString()} lines would be numbered
              {totals.skipped > 0 &&
                `, ${totals.skipped.toLocaleString()} position${totals.skipped === 1 ? "" : "s"} skipped`}
              .
            </Typography>

            {preview.length > 0 && (
              <Table size="small">
                <TableHead>
                  <TableRow>
                    <TableCell>Organisation</TableCell>
                    <TableCell align="right">Lines</TableCell>
                    <TableCell>First</TableCell>
                    <TableCell>Last</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {preview
                    .filter((row) => row.numbered > 0)
                    .map((row) => (
                      <TableRow key={row.fo_code}>
                        <TableCell>{row.fo_code}</TableCell>
                        <TableCell align="right">{row.numbered}</TableCell>
                        <TableCell>{row.first ?? "—"}</TableCell>
                        <TableCell>{row.last ?? "—"}</TableCell>
                      </TableRow>
                    ))}
                </TableBody>
              </Table>
            )}

            {totals.problems.length > 0 && (
              <Alert severity="warning">
                <AlertTitle>
                  {totals.problems.length} issue
                  {totals.problems.length === 1 ? "" : "s"} to review
                </AlertTitle>
                <Stack component="ul" sx={{ pl: 2, m: 0 }}>
                  {totals.problems.slice(0, 10).map((problem) => (
                    <Typography component="li" variant="caption" key={problem}>
                      {problem}
                    </Typography>
                  ))}
                </Stack>
                {totals.problems.length > 10 && (
                  <Typography variant="caption">
                    …and {totals.problems.length - 10} more.
                  </Typography>
                )}
              </Alert>
            )}

            {totals.numbered === 0 && (
              <Alert severity="info">
                No lines to number. Every line in this scope is already numbered.
              </Alert>
            )}
          </Stack>
        )}
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={busy}>
          Close
        </Button>
        <Button onClick={() => void run(true)} disabled={busy}>
          {preview ? "Run dry run again" : "Preview (dry run)"}
        </Button>
        {/* Only offered once a dry run has been seen. */}
        <Button
          variant="contained"
          onClick={() => void run(false)}
          disabled={busy || !preview || (totals?.numbered ?? 0) === 0}
        >
          Assign numbers
        </Button>
      </DialogActions>
    </Dialog>
  );
}
