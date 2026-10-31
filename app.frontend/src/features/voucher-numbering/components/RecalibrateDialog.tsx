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
import { recalibrateNumbers } from "../api";
import type {
  FormatOption,
  RecalibrationResponse,
  VoucherCodeFormat,
} from "../types";

interface Props {
  open: boolean;
  formats: FormatOption[];
  current: VoucherCodeFormat;
  onClose: () => void;
  onDone: () => void;
}

/** A reason is required for a real run, and ten characters is the floor. */
const MIN_NOTE = 10;

/**
 * Renumber vouchers that already exist.
 *
 * The most dangerous dialog in the console, laid out to be slow on purpose:
 * dry run, read the consequences, write a reason, then do it. The write button
 * does not exist until a plan has been seen.
 *
 * The number that matters is "need telling" — beneficiaries holding a number
 * that is about to stop being theirs. Once a run is applied this dialog lists
 * them by organisation with their old and new codes, because a count with no
 * list is something nobody can act on.
 */
export default function RecalibrateDialog({
  open,
  formats,
  current,
  onClose,
  onDone,
}: Props) {
  const toast = useToast();
  const [target, setTarget] = useState<VoucherCodeFormat>(
    current === "RANDOM" ? "SEQUENTIAL" : "RANDOM",
  );
  const [foCode, setFoCode] = useState("");
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [plan, setPlan] = useState<RecalibrationResponse | null>(null);
  const [applied, setApplied] = useState<RecalibrationResponse | null>(null);

  const noteTooShort = note.trim().length < MIN_NOTE;

  const run = async (dryRun: boolean) => {
    setBusy(true);
    try {
      const result = await recalibrateNumbers({
        format: target,
        fo_code: foCode.trim() || undefined,
        dry_run: dryRun,
        note: note.trim() || undefined,
      });

      if (dryRun) {
        setPlan(result);
      } else {
        setApplied(result);
        toast.success(
          `${result.data.vouchers_renumbered.toLocaleString()} vouchers renumbered.`,
        );
      }
    } catch {
      toast.error(
        dryRun
          ? "Unable to prepare the dry run."
          : "The renumbering could not be completed. No changes were made.",
      );
    } finally {
      setBusy(false);
    }
  };

  const close = () => {
    const didWork = applied !== null;
    setPlan(null);
    setApplied(null);
    setNote("");
    setFoCode("");
    if (didWork) onDone();
    else onClose();
  };

  const shown = applied ?? plan;

  return (
    <Dialog
      open={open}
      onClose={busy ? undefined : close}
      maxWidth="md"
      fullWidth
    >
      <DialogTitle>
        {applied ? "Renumbering complete" : "Renumber existing vouchers"}
      </DialogTitle>
      <DialogContent>
        {!applied && (
          <>
            <Alert severity="warning" sx={{ mb: 3 }}>
              <AlertTitle>This changes numbers already held by beneficiaries</AlertTitle>
              Every previous number remains valid at a counter indefinitely; no
              beneficiary will be turned away. However, printed sheets will no
              longer match, and the beneficiaries listed on them must be notified.
            </Alert>

            <Stack spacing={2}>
              <TextField
                select
                label="Change numbers to"
                value={target}
                onChange={(event) => {
                  setTarget(event.target.value as VoucherCodeFormat);
                  setPlan(null);
                }}
                disabled={busy}
              >
                {formats.map((format) => (
                  <MenuItem key={format.value} value={format.value}>
                    {format.label} — {format.example}
                  </MenuItem>
                ))}
              </TextField>

              <TextField
                label="Limit to one organisation (optional)"
                placeholder="e.g. MZS014"
                value={foCode}
                onChange={(event) => {
                  setFoCode(event.target.value.toUpperCase());
                  setPlan(null);
                }}
                disabled={busy}
                helperText="Leave blank to include every voucher. Processing one organisation first is recommended."
              />
            </Stack>
          </>
        )}

        {shown && (
          <Stack spacing={2} sx={{ mt: 3 }}>
            <Typography variant="subtitle2">
              {applied
                ? "Result"
                : "Dry run — no changes have been made yet"}
            </Typography>

            <Table size="small">
              <TableBody>
                <TableRow>
                  <TableCell>Vouchers examined</TableCell>
                  <TableCell align="right">
                    {shown.data.vouchers_examined.toLocaleString()}
                  </TableCell>
                </TableRow>
                <TableRow>
                  <TableCell>Numbers changed</TableCell>
                  <TableCell align="right">
                    {shown.data.vouchers_renumbered.toLocaleString()}
                  </TableCell>
                </TableRow>
                <TableRow>
                  <TableCell>New numbers assigned on the beneficiary list</TableCell>
                  <TableCell align="right">
                    {shown.data.roster_lines_numbered.toLocaleString()}
                  </TableCell>
                </TableRow>
                <TableRow>
                  <TableCell>
                    <strong>Beneficiaries to be notified</strong>
                  </TableCell>
                  <TableCell align="right">
                    <strong>
                      {shown.data.reprints_needed.toLocaleString()}
                    </strong>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>

            {shown.data.reprints_needed > 0 && (
              <Alert severity="warning">
                <AlertTitle>
                  {shown.data.reprints_needed.toLocaleString()} beneficiar
                  {shown.data.reprints_needed === 1 ? "y" : "ies"} already had
                  their number
                </AlertTitle>
                Their printed sheet or SMS is now out of date. Their previous
                number remains valid, so they can still collect, but they should
                be given the new number.
              </Alert>
            )}

            {shown.data.problems.length > 0 && (
              <Alert severity="info">
                <AlertTitle>
                  {shown.data.problems.length} item
                  {shown.data.problems.length === 1 ? "" : "s"} not changed
                </AlertTitle>
                <Stack component="ul" sx={{ pl: 2, m: 0 }}>
                  {shown.data.problems.slice(0, 10).map((problem) => (
                    <Typography component="li" variant="caption" key={problem}>
                      {problem}
                    </Typography>
                  ))}
                </Stack>
                {shown.data.problems.length > 10 && (
                  <Typography variant="caption">
                    …and {shown.data.problems.length - 10} more.
                  </Typography>
                )}
              </Alert>
            )}

            {/* Only an applied run has a list; a plan has a warning. */}
            {applied && applied.meta.reprints.length > 0 && (
              <>
                <Typography variant="subtitle2">Beneficiaries to notify</Typography>
                {applied.meta.reprints.map((group) => (
                  <Stack key={group.fo_code ?? "none"} spacing={1}>
                    <Typography variant="body2">
                      <strong>{group.fo_code ?? "No organisation"}</strong>
                      {group.fo_name ? ` — ${group.fo_name}` : ""} (
                      {group.beneficiaries})
                    </Typography>
                    <Table size="small">
                      <TableHead>
                        <TableRow>
                          <TableCell>Beneficiary</TableCell>
                          <TableCell>Old number</TableCell>
                          <TableCell>New number</TableCell>
                        </TableRow>
                      </TableHead>
                      <TableBody>
                        {group.codes.slice(0, 50).map((row) => (
                          <TableRow key={row.old_code}>
                            <TableCell>
                              {row.farmer_name ?? "—"}
                              {row.farmer_code ? ` (${row.farmer_code})` : ""}
                            </TableCell>
                            <TableCell>{row.old_code}</TableCell>
                            <TableCell>{row.new_code}</TableCell>
                          </TableRow>
                        ))}
                      </TableBody>
                    </Table>
                    {group.codes.length > 50 && (
                      <Typography variant="caption" color="text.secondary">
                        Showing the first 50 of {group.codes.length}.
                      </Typography>
                    )}
                  </Stack>
                ))}
              </>
            )}
          </Stack>
        )}

        {!applied && (
          <TextField
            label="Reason for renumbering"
            placeholder="e.g. PMU instruction of 24 October — switch to printed sheets"
            fullWidth
            multiline
            minRows={2}
            value={note}
            onChange={(event) => setNote(event.target.value)}
            disabled={busy}
            error={note.length > 0 && noteTooShort}
            helperText={
              noteTooShort
                ? `Required before any change is made. Minimum ${MIN_NOTE} characters.`
                : "Recorded in the audit trail with this run."
            }
            sx={{ mt: 3 }}
          />
        )}
      </DialogContent>
      <DialogActions>
        <Button onClick={close} disabled={busy}>
          {applied ? "Done" : "Cancel"}
        </Button>
        {!applied && (
          <>
            <Button onClick={() => void run(true)} disabled={busy}>
              {plan ? "Run dry run again" : "Preview changes (dry run)"}
            </Button>
            <Button
              variant="contained"
              color="warning"
              onClick={() => void run(false)}
              disabled={
                busy ||
                !plan ||
                noteTooShort ||
                plan.data.vouchers_renumbered === 0
              }
            >
              Apply renumbering
            </Button>
          </>
        )}
      </DialogActions>
    </Dialog>
  );
}
