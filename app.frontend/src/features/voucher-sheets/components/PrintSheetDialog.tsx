import { useCallback, useEffect, useState } from "react";
import Alert from "@mui/material/Alert";
import AlertTitle from "@mui/material/AlertTitle";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import Stack from "@mui/material/Stack";
import Table from "@mui/material/Table";
import TableBody from "@mui/material/TableBody";
import TableCell from "@mui/material/TableCell";
import TableHead from "@mui/material/TableHead";
import TableRow from "@mui/material/TableRow";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import { previewSheet, printSheet } from "../api";
import type { SheetPreviewResponse } from "../types";

interface PrintSheetDialogProps {
  foCode: string | null;
  onClose: () => void;
  onPrinted: () => void;
  /** Whether this user holds `voucher_numbering.print_sheet`. */
  mayPrint: boolean;
}

/**
 * What is about to be put on paper, before it is put on paper.
 *
 * The preview is the point of this dialog. A sheet is the only document in the
 * programme that carries live voucher numbers out of the building, so the
 * person pressing Print should have already seen how many numbers that is, who
 * is missing from it, and how many times this FO has been printed before.
 *
 * Two deliberate frictions:
 *
 *  - **A reprint needs a reason.** The first print of an FO is ordinary and
 *    asks for nothing. The fifth is a question, and a question with nobody's
 *    sentence attached is one nobody can answer a year later.
 *  - **The preview is free, the print is not.** Looking records nothing;
 *    pressing Print writes a row with a reference that goes on every page.
 */
export default function PrintSheetDialog({
  foCode,
  onClose,
  onPrinted,
  mayPrint,
}: PrintSheetDialogProps) {
  const [preview, setPreview] = useState<SheetPreviewResponse | null>(null);
  const [loading, setLoading] = useState(false);
  const [printing, setPrinting] = useState(false);
  const [note, setNote] = useState("");
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async (code: string) => {
    setLoading(true);
    setError(null);
    try {
      setPreview(await previewSheet(code));
    } catch {
      setError("Unable to load the sheet for this FO.");
      setPreview(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    setNote("");
    setPreview(null);
    if (foCode) void load(foCode);
  }, [foCode, load]);

  const priorPrints = preview?.meta.prints ?? [];
  const isReprint = priorPrints.length > 0;
  const noteTooShort = isReprint && note.trim().length < 10;

  const print = async () => {
    if (!foCode) return;
    setPrinting(true);
    setError(null);
    try {
      await printSheet(foCode, note.trim() || undefined);
      onPrinted();
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Unable to print the sheet.");
    } finally {
      setPrinting(false);
    }
  };

  return (
    <Dialog open={foCode !== null} onClose={() => !printing && onClose()} maxWidth="md" fullWidth>
      <DialogTitle sx={{ fontWeight: 700 }}>
        Print the voucher sheet for FO {foCode}
      </DialogTitle>

      <DialogContent dividers>
        {loading && (
          <Box sx={{ display: "flex", justifyContent: "center", p: 4 }}>
            <CircularProgress size={28} />
          </Box>
        )}

        {!loading && preview && (
          <Stack spacing={2}>
            <Box>
              <Typography sx={{ fontSize: 14, fontWeight: 700 }}>
                {preview.data.fo_name ?? preview.data.fo_code}
              </Typography>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                {[preview.data.district_name, preview.data.epa_name]
                  .filter(Boolean)
                  .join(" · ") || "No district recorded"}
              </Typography>
            </Box>

            <Stack direction="row" gap={0.75} sx={{ flexWrap: "wrap" }}>
              <Chip
                size="small"
                color="primary"
                variant="outlined"
                label={`${preview.data.totals.lines_numbered} voucher numbers`}
                sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
              />
              <Chip
                size="small"
                variant="outlined"
                label={`${preview.data.totals.lines_total} on the PMU list`}
                sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
              />
              <Chip
                size="small"
                variant="outlined"
                label={`${preview.data.totals.lines_enrolled} already enrolled`}
                sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
              />
              {preview.data.totals.lines_unnumbered > 0 && (
                <Chip
                  size="small"
                  color="warning"
                  variant="outlined"
                  label={`${preview.data.totals.lines_unnumbered} without a number`}
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
              )}
              <Chip
                size="small"
                variant="outlined"
                label={preview.meta.code_format_label}
                sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
              />
            </Stack>

            {/* What the paper is, said before it exists. */}
            <Alert severity="warning" sx={{ fontSize: 12.5 }}>
              <AlertTitle sx={{ fontSize: 13, fontWeight: 700 }}>
                This sheet is a list of live voucher numbers
              </AlertTitle>
              It is watermarked and stamped with a print reference, your name and
              the time of printing. As stated on the sheet, the counter must still
              verify the beneficiary by fingerprint or national ID card before any
              inputs are issued. Required verification:{" "}
              {preview.meta.verification_policy_label}.
            </Alert>

            {preview.data.totals.lines_unnumbered > 0 && (
              <Alert severity="info" sx={{ fontSize: 12.5 }}>
                <strong>{preview.data.totals.lines_unnumbered}</strong> of these
                beneficiaries have no number yet. They are printed at the end of
                the sheet rather than left off it, so that no beneficiary is
                omitted, but no inputs can be issued to them until numbers are
                generated.
              </Alert>
            )}

            {!preview.meta.printable && (
              <Alert severity="error" sx={{ fontSize: 12.5 }}>
                No beneficiary in this FO has a voucher number, so the sheet would
                print an empty column. Generate numbers for this FO first.
              </Alert>
            )}

            {isReprint && (
              <Alert severity="warning" sx={{ fontSize: 12.5 }}>
                This FO has been printed <strong>{priorPrints.length}</strong>{" "}
                {priorPrints.length === 1 ? "time" : "times"} already. Each sheet
                carries the same numbers and a different reference, so earlier
                copies remain valid. Retrieve earlier copies where possible.
              </Alert>
            )}

            {priorPrints.length > 0 && (
              <Box>
                <Typography
                  sx={{
                    fontSize: 11,
                    fontWeight: 700,
                    letterSpacing: 0.6,
                    textTransform: "uppercase",
                    color: "text.secondary",
                    mb: 0.75,
                  }}
                >
                  Already printed
                </Typography>
                <Table size="small">
                  <TableHead>
                    <TableRow>
                      <TableCell>Reference</TableCell>
                      <TableCell>Print no.</TableCell>
                      <TableCell>Printed by</TableCell>
                      <TableCell>Printed at</TableCell>
                      <TableCell>Reason</TableCell>
                    </TableRow>
                  </TableHead>
                  <TableBody>
                    {priorPrints.map((p) => (
                      <TableRow key={p.id}>
                        <TableCell sx={{ fontFamily: "monospace", fontWeight: 600 }}>
                          {p.reference}
                        </TableCell>
                        <TableCell>{p.reprint_number}</TableCell>
                        <TableCell>{p.printed_by ?? "—"}</TableCell>
                        <TableCell>
                          {p.printed_at ? new Date(p.printed_at).toLocaleString() : "—"}
                        </TableCell>
                        <TableCell sx={{ color: "text.secondary" }}>{p.note ?? "—"}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </Box>
            )}

            <TextField
              size="small"
              fullWidth
              multiline
              minRows={2}
              label={isReprint ? "Reason for reprint" : "Reason (optional)"}
              placeholder="e.g. Original sheet damaged."
              value={note}
              disabled={printing}
              onChange={(e) => setNote(e.target.value)}
              error={noteTooShort && note.length > 0}
              helperText={
                isReprint
                  ? "Enter at least one full sentence. The reason is printed on the sheet and recorded."
                  : "Printed on the sheet and recorded."
              }
            />

            {error && <Alert severity="error">{error}</Alert>}
          </Stack>
        )}

        {!loading && !preview && error && <Alert severity="error">{error}</Alert>}
      </DialogContent>

      <DialogActions sx={{ px: 3, py: 2 }}>
        <Button color="inherit" onClick={onClose} disabled={printing}>
          Cancel
        </Button>
        <Button
          variant="contained"
          onClick={() => void print()}
          disabled={
            printing || !preview || !preview.meta.printable || !mayPrint || noteTooShort
          }
          startIcon={printing ? <CircularProgress size={14} color="inherit" /> : undefined}
          sx={{ fontWeight: 700 }}
        >
          {printing ? "Printing…" : "Print the sheet"}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
