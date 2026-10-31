import { useCallback, useEffect, useState } from "react";
import Alert from "@mui/material/Alert";
import AlertTitle from "@mui/material/AlertTitle";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import Divider from "@mui/material/Divider";
import LinearProgress from "@mui/material/LinearProgress";
import Stack from "@mui/material/Stack";
import Table from "@mui/material/Table";
import TableBody from "@mui/material/TableBody";
import TableCell from "@mui/material/TableCell";
import TableHead from "@mui/material/TableHead";
import TableRow from "@mui/material/TableRow";
import Typography from "@mui/material/Typography";
import PageHeader from "../../../components/resource/PageHeader";
import EmptyState from "../../../components/resource/EmptyState";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { getNumberingStatus, listRecalibrationRuns } from "../api";
import ChangeFormatDialog from "../components/ChangeFormatDialog";
import GenerateNumbersDialog from "../components/GenerateNumbersDialog";
import RecalibrateDialog from "../components/RecalibrateDialog";
import type { FormatOption, NumberingStatus, RunSummary } from "../types";

/**
 * How voucher numbers are made, and what to do when that changes.
 *
 * Three jobs, in order of how much damage they can do:
 *
 * 1. **Change the format** for numbers issued from now on. Safe — nothing
 *    already issued moves.
 * 2. **Generate numbers** onto roster lines so a sheet can be printed.
 *    Additive — it fills blanks and leaves existing numbers alone.
 * 3. **Renumber existing vouchers.** Destructive, and the only one that can
 *    make a sheet somebody is holding wrong.
 *
 * The page is laid out in that order and each one says plainly what it will
 * and will not touch, because the difference between them is the whole
 * safety story and "I thought changing the format would fix the old ones" is
 * the mistake this page exists to prevent.
 */
export default function VoucherNumberingPage() {
  const { can } = useAuth();
  const toast = useToast();

  const canSetFormat = can("voucher_numbering.set_format");
  const canGenerate = can("voucher_numbering.generate");
  const canRecalibrate = can("voucher_numbering.recalibrate");

  const [status, setStatus] = useState<NumberingStatus | null>(null);
  const [formats, setFormats] = useState<FormatOption[]>([]);
  const [fosAwaiting, setFosAwaiting] = useState<string[]>([]);
  const [runs, setRuns] = useState<RunSummary[]>([]);
  const [loading, setLoading] = useState(true);

  const [formatOpen, setFormatOpen] = useState(false);
  const [generateOpen, setGenerateOpen] = useState(false);
  const [recalibrateOpen, setRecalibrateOpen] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [numbering, history] = await Promise.all([
        getNumberingStatus(),
        listRecalibrationRuns(),
      ]);
      setStatus(numbering.data);
      setFormats(numbering.meta.formats);
      setFosAwaiting(numbering.meta.fos_awaiting_numbers);
      setRuns(history);
    } catch {
      toast.error("Unable to load the numbering settings.");
    } finally {
      setLoading(false);
    }
  }, [toast]);

  useEffect(() => {
    void load();
  }, [load]);

  if (loading && !status) {
    return (
      <Box sx={{ display: "flex", justifyContent: "center", p: 6 }}>
        <CircularProgress />
      </Box>
    );
  }

  if (!status) {
    return (
      <EmptyState
        title="Numbering is unavailable"
        description="The server did not respond. Try again, or confirm that you have permission to view voucher numbering."
      />
    );
  }

  const numberedPercent =
    status.roster_total === 0
      ? 0
      : Math.round((status.roster_numbered / status.roster_total) * 100);

  return (
    <Box>
      <PageHeader
        title="Voucher numbering"
        subtitle="Voucher number format, number generation and renumbering of existing vouchers."
      />

      {/* The single most important fact on the page: whether the numbers
          currently in circulation can be guessed. */}
      {status.guessable ? (
        <Alert severity="warning" sx={{ mb: 3 }}>
          <AlertTitle>These numbers are predictable</AlertTitle>
          {status.format_label} numbers are issued in sequence, so the holder of
          one number can infer the next. A voucher number alone must never be
          sufficient to collect inputs; the counter must also verify the person
          by fingerprint or National ID card.
        </Alert>
      ) : (
        <Alert severity="success" sx={{ mb: 3 }}>
          <AlertTitle>These numbers are not predictable</AlertTitle>
          {status.format_label} numbers are generated at random, so one number
          reveals nothing about another. They cannot be printed in advance,
          because a number is created only when the voucher is issued.
        </Alert>
      )}

      <Stack spacing={3}>
        <Stack
          direction={{ xs: "column", md: "row" }}
          spacing={3}
          alignItems="stretch"
        >
          {/* ── 1. The format ──────────────────────────────────────────── */}
          <Box sx={{ flex: 1 }}>
            <Card variant="outlined" sx={{ height: "100%" }}>
              <CardContent>
                <Typography variant="overline" color="text.secondary">
                  Step 1 — safe
                </Typography>
                <Typography variant="h6" gutterBottom>
                  Number format
                </Typography>

                <Stack
                  direction="row"
                  spacing={1}
                  alignItems="center"
                  sx={{ mb: 2 }}
                >
                  <Chip
                    label={status.format_label}
                    color={status.guessable ? "warning" : "success"}
                  />
                  {status.guessable && (
                    <Chip
                      label="Can be printed in advance"
                      size="small"
                      variant="outlined"
                    />
                  )}
                </Stack>

                <Typography
                  variant="body2"
                  color="text.secondary"
                  sx={{ mb: 2 }}
                >
                  Changing this affects <strong>new</strong> vouchers only.
                  Issued vouchers and printed sheets are not affected. To
                  renumber existing vouchers, use step 3.
                </Typography>

                <Button
                  variant="outlined"
                  disabled={!canSetFormat}
                  onClick={() => setFormatOpen(true)}
                >
                  Change format
                </Button>
                {!canSetFormat && (
                  <Typography
                    variant="caption"
                    display="block"
                    sx={{ mt: 1 }}
                    color="text.secondary"
                  >
                    You do not have permission to change this.
                  </Typography>
                )}
              </CardContent>
            </Card>
          </Box>

          {/* ── 2. Generation ──────────────────────────────────────────── */}
          <Box sx={{ flex: 1 }}>
            <Card variant="outlined" sx={{ height: "100%" }}>
              <CardContent>
                <Typography variant="overline" color="text.secondary">
                  Step 2 — additive
                </Typography>
                <Typography variant="h6" gutterBottom>
                  Numbers on the beneficiary list
                </Typography>

                <Typography variant="body2" sx={{ mb: 1 }}>
                  {status.roster_numbered.toLocaleString()} of{" "}
                  {status.roster_total.toLocaleString()} lines numbered
                </Typography>
                <LinearProgress
                  variant="determinate"
                  value={numberedPercent}
                  sx={{ height: 8, borderRadius: 4, mb: 2 }}
                />

                <Typography
                  variant="body2"
                  color="text.secondary"
                  sx={{ mb: 2 }}
                >
                  {status.roster_unnumbered.toLocaleString()} awaiting numbers,
                  across {status.fos_awaiting} farmer organisation
                  {status.fos_awaiting === 1 ? "" : "s"}. A number on the
                  beneficiary list is a reference only —{" "}
                  <strong>it grants nothing</strong> until an enrolled
                  beneficiary is verified against that line and validated.
                </Typography>

                <Button
                  variant="outlined"
                  disabled={!canGenerate || status.roster_unnumbered === 0}
                  onClick={() => setGenerateOpen(true)}
                >
                  Generate numbers
                </Button>
                {status.roster_unnumbered === 0 && status.roster_total > 0 && (
                  <Typography
                    variant="caption"
                    display="block"
                    sx={{ mt: 1 }}
                    color="text.secondary"
                  >
                    All lines are numbered.
                  </Typography>
                )}
              </CardContent>
            </Card>
          </Box>
        </Stack>

        {/* ── 3. Renumbering ──────────────────────────────────────────── */}
        <Box>
          <Card variant="outlined" sx={{ borderColor: "warning.main" }}>
            <CardContent>
              <Typography variant="overline" color="warning.main">
                Step 3 — destructive
              </Typography>
              <Typography variant="h6" gutterBottom>
                Renumber vouchers that already exist
              </Typography>

              <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                Required only when the format changes <em>after</em> numbers have
                been issued. Once a voucher number has been distributed — on a
                printed sheet, in an SMS, or in a counter record book —
                renumbering does not update those copies.
              </Typography>

              <Alert severity="info" sx={{ mb: 2 }}>
                <AlertTitle>Previous numbers remain valid</AlertTitle>
                Every number a voucher has held remains valid at a counter
                indefinitely. A beneficiary presenting a previous number is
                served. The system also informs the dealer that the number has
                changed, so the records can be corrected.
              </Alert>

              <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                A dry run shows exactly what would change, including which
                beneficiaries hold a number that would no longer be assigned to
                them. Redeemed and cancelled vouchers are never changed.
              </Typography>

              <Button
                variant="outlined"
                color="warning"
                disabled={!canRecalibrate}
                onClick={() => setRecalibrateOpen(true)}
              >
                Plan a renumbering
              </Button>
              {!canRecalibrate && (
                <Typography
                  variant="caption"
                  display="block"
                  sx={{ mt: 1 }}
                  color="text.secondary"
                >
                  This requires a separate permission, which is not granted by
                  default.
                </Typography>
              )}
            </CardContent>
          </Card>
        </Box>

        {/* ── History ─────────────────────────────────────────────────── */}
        <Box>
          <Card variant="outlined">
            <CardContent>
              <Typography variant="h6" gutterBottom>
                Renumbering history
              </Typography>
              <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                Dry runs are recorded alongside applied runs, so each approved
                renumbering can be traced to the plan that was reviewed.
              </Typography>

              {runs.length === 0 ? (
                <Typography variant="body2" color="text.secondary">
                  No renumbering has been planned or applied.
                </Typography>
              ) : (
                <Table size="small">
                  <TableHead>
                    <TableRow>
                      <TableCell>Date</TableCell>
                      <TableCell>Run</TableCell>
                      <TableCell>Change</TableCell>
                      <TableCell>Scope</TableCell>
                      <TableCell align="right">Renumbered</TableCell>
                      <TableCell align="right">Notifications required</TableCell>
                      <TableCell>Performed by</TableCell>
                    </TableRow>
                  </TableHead>
                  <TableBody>
                    {runs.map((run) => (
                      <TableRow key={run.id}>
                        <TableCell>
                          {run.created_at
                            ? new Date(run.created_at).toLocaleString()
                            : "—"}
                        </TableCell>
                        <TableCell>
                          <Chip
                            size="small"
                            label={
                              run.mode === "APPLIED" ? "Applied" : "Dry run"
                            }
                            color={
                              run.mode === "APPLIED" ? "primary" : "default"
                            }
                            variant={
                              run.mode === "APPLIED" ? "filled" : "outlined"
                            }
                          />
                        </TableCell>
                        <TableCell>
                          {run.from_format ?? "—"} → {run.to_format}
                        </TableCell>
                        <TableCell>{run.scope_fo_code ?? "All"}</TableCell>
                        <TableCell align="right">
                          {run.vouchers_renumbered.toLocaleString()}
                        </TableCell>
                        <TableCell align="right">
                          {run.reprints_needed > 0 ? (
                            <Chip
                              size="small"
                              color="warning"
                              label={run.reprints_needed.toLocaleString()}
                            />
                          ) : (
                            "0"
                          )}
                        </TableCell>
                        <TableCell>{run.performed_by ?? "—"}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              )}
            </CardContent>
          </Card>
        </Box>
      </Stack>

      <Divider sx={{ my: 4 }} />

      <ChangeFormatDialog
        open={formatOpen}
        formats={formats}
        current={status.format}
        onClose={() => setFormatOpen(false)}
        onDone={() => {
          setFormatOpen(false);
          void load();
        }}
      />

      <GenerateNumbersDialog
        open={generateOpen}
        fosAwaiting={fosAwaiting}
        onClose={() => setGenerateOpen(false)}
        onDone={() => {
          setGenerateOpen(false);
          void load();
        }}
      />

      <RecalibrateDialog
        open={recalibrateOpen}
        formats={formats}
        current={status.format}
        onClose={() => setRecalibrateOpen(false)}
        onDone={() => {
          setRecalibrateOpen(false);
          void load();
        }}
      />
    </Box>
  );
}
