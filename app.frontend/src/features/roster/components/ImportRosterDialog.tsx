import { useCallback, useEffect, useRef, useState } from "react";
import {
  Alert,
  AlertTitle,
  Box,
  Button,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  LinearProgress,
  Link,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableRow,
  Typography,
} from "@mui/material";
import UploadFileIcon from "@mui/icons-material/esm/UploadFile";
import { getImport, listImportErrors, uploadImport } from "../api";
import type { ImportBatch, ImportBatchError } from "../types";

/**
 * Load PMU's spreadsheet.
 *
 * The dialog is built around one idea: **look before you leap.** A dry run
 * does identical work to a real load — every row parsed, every district, EPA
 * and section resolved, every complaint recorded — and then rolls the
 * transaction back. So what you read afterwards is exactly what a commit
 * would produce. On a file of 23,000 beneficiaries that is the difference
 * between finding a problem now and finding it in the database.
 *
 * The commit button therefore does not appear until a dry run has finished.
 * Not a nag: a load that quietly half-worked on somebody's official list is
 * very hard to unpick afterwards.
 *
 * Two rules the import itself keeps, worth knowing while reading this screen:
 * it never refuses a row, and it never repairs one. A dropped row is a
 * beneficiary nobody goes looking for; a repaired national ID is a typo
 * promoted to a fact. Everything questionable comes back as a warning in the
 * list below, with the row number, so somebody can go and ask.
 */
export default function ImportRosterDialog({
  open,
  onClose,
  onFinished,
}: {
  open: boolean;
  onClose: () => void;
  onFinished: () => void | Promise<void>;
}) {
  const [file, setFile] = useState<File | null>(null);
  const [uploadPercent, setUploadPercent] = useState<number | null>(null);
  const [batch, setBatch] = useState<ImportBatch | null>(null);
  const [warnings, setWarnings] = useState<ImportBatchError[]>([]);
  const [warningTotal, setWarningTotal] = useState(0);
  const [failure, setFailure] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const pollRef = useRef<number | null>(null);

  const stopPolling = useCallback(() => {
    if (pollRef.current !== null) {
      window.clearInterval(pollRef.current);
      pollRef.current = null;
    }
  }, []);

  useEffect(() => stopPolling, [stopPolling]);

  const reset = useCallback(() => {
    stopPolling();
    setFile(null);
    setUploadPercent(null);
    setBatch(null);
    setWarnings([]);
    setWarningTotal(0);
    setFailure(null);
    setBusy(false);
  }, [stopPolling]);

  /** Follow a run to the end, then read its complaints. */
  const watch = useCallback(
    (id: string) => {
      stopPolling();
      pollRef.current = window.setInterval(async () => {
        try {
          const latest = await getImport(id);
          setBatch(latest);

          if (latest.is_final) {
            stopPolling();
            setBusy(false);

            // Warnings, not errors: the rows the import kept but could not
            // make sense of. That list IS the cleaning worklist.
            const problems = await listImportErrors(id, { per_page: 200 });
            setWarnings(problems.data);
            setWarningTotal(problems.meta.total);

            if (latest.mode === "commit") {
              await onFinished();
            }
          }
        } catch (error) {
          stopPolling();
          setBusy(false);
          setFailure(
            error instanceof Error
              ? error.message
              : "Unable to retrieve the import status. Check the import history.",
          );
        }
      }, 1500);
    },
    [onFinished, stopPolling],
  );

  const start = useCallback(
    async (mode: "dry_run" | "commit") => {
      if (!file) return;
      setBusy(true);
      setFailure(null);
      setWarnings([]);
      setUploadPercent(0);

      try {
        const created = await uploadImport(file, mode, setUploadPercent);
        setUploadPercent(null);
        setBatch(created);
        watch(created.id);
      } catch (error) {
        setBusy(false);
        setUploadPercent(null);
        setFailure(
          error instanceof Error ? error.message : "The upload was rejected.",
        );
      }
    },
    [file, watch],
  );

  const dryRunDone =
    batch?.mode === "dry_run" && batch.is_final && batch.status === "completed";
  const committed =
    batch?.mode === "commit" && batch.is_final && batch.status === "completed";

  return (
    <Dialog
      open={open}
      onClose={busy ? undefined : () => { reset(); onClose(); }}
      maxWidth="md"
      fullWidth
    >
      <DialogTitle sx={{ fontSize: 16, fontWeight: 700 }}>
        Import beneficiary list
      </DialogTitle>

      <DialogContent dividers>
        <Stack spacing={2}>
          <Alert severity="info" variant="outlined">
            <AlertTitle sx={{ fontSize: 13.5 }}>Run a dry run first</AlertTitle>
            <Typography sx={{ fontSize: 12.5, lineHeight: 1.6 }}>
              A dry run performs every step of an import and then rolls back
              all changes, so the results shown are exactly what an import
              would produce. No data is saved until Commit is selected.
            </Typography>
          </Alert>

          <Box>
            <Button
              component="label"
              variant="outlined"
              startIcon={<UploadFileIcon />}
              disabled={busy}
            >
              {file ? "Select a different file" : "Select the spreadsheet"}
              <input
                hidden
                type="file"
                accept=".xlsx,.csv,.txt"
                onChange={(event) => {
                  const chosen = event.target.files?.[0] ?? null;
                  setFile(chosen);
                  setBatch(null);
                  setWarnings([]);
                  setFailure(null);
                }}
              />
            </Button>
            {file && (
              <Typography sx={{ fontSize: 12.5, mt: 1, color: "text.secondary" }}>
                {file.name} · {(file.size / 1024 / 1024).toFixed(1)} MB
              </Typography>
            )}
            <Typography sx={{ fontSize: 11.5, mt: 0.75, color: "text.secondary" }}>
              .xlsx or .csv. Legacy .xls files are not accepted; open the file
              in Excel and use “Save As” to save it as .xlsx.
            </Typography>
          </Box>

          {uploadPercent !== null && (
            <Box>
              <Typography sx={{ fontSize: 12, mb: 0.5 }}>
                Uploading file… {uploadPercent}%
              </Typography>
              <LinearProgress variant="determinate" value={uploadPercent} />
            </Box>
          )}

          {batch && !batch.is_final && (
            <Box>
              <Typography sx={{ fontSize: 12.5, mb: 0.5 }}>
                {batch.mode === "dry_run" ? "Dry run" : "Importing"} ·{" "}
                {batch.status_label}
                {batch.total_rows
                  ? ` · ${(batch.processed_rows ?? 0).toLocaleString()} of ${batch.total_rows.toLocaleString()} rows`
                  : ""}
              </Typography>
              <LinearProgress
                variant={batch.total_rows ? "determinate" : "indeterminate"}
                value={
                  batch.total_rows
                    ? ((batch.processed_rows ?? 0) / batch.total_rows) * 100
                    : undefined
                }
              />
            </Box>
          )}

          {batch?.failure_message && (
            <Alert severity="error" variant="outlined">
              <AlertTitle sx={{ fontSize: 13.5 }}>
                The import was stopped
              </AlertTitle>
              <Typography sx={{ fontSize: 12.5 }}>
                {batch.failure_message}
              </Typography>
            </Alert>
          )}

          {failure && (
            <Alert severity="error" variant="outlined">
              <Typography sx={{ fontSize: 12.5 }}>{failure}</Typography>
            </Alert>
          )}

          {batch?.is_final && batch.status === "completed" && (
            <Outcome batch={batch} committed={committed} />
          )}

          {warnings.length > 0 && (
            <Worklist
              warnings={warnings}
              total={warningTotal}
              importId={batch!.id}
            />
          )}
        </Stack>
      </DialogContent>

      <DialogActions sx={{ px: 3, py: 2 }}>
        <Button
          onClick={() => {
            reset();
            onClose();
          }}
          disabled={busy}
        >
          {committed ? "Done" : "Cancel"}
        </Button>

        {!committed && (
          <Button
            variant="outlined"
            onClick={() => void start("dry_run")}
            disabled={!file || busy}
          >
            Dry run
          </Button>
        )}

        {/* Only after a clean dry run. A half-applied load of somebody's
            official list is very hard to unpick. */}
        {dryRunDone && (
          <Button
            variant="contained"
            onClick={() => void start("commit")}
            disabled={busy}
          >
            Commit
          </Button>
        )}
      </DialogActions>
    </Dialog>
  );
}

function Outcome({
  batch,
  committed,
}: {
  batch: ImportBatch;
  committed: boolean;
}) {
  const tallies = (batch.summary?.tallies ?? batch.summary) as
    | Record<string, number>
    | undefined;

  return (
    <Alert severity={committed ? "success" : "info"} variant="outlined">
      <AlertTitle sx={{ fontSize: 13.5 }}>
        {committed ? "Import complete" : "Dry run complete. No data was saved."}
      </AlertTitle>
      <Stack direction="row" spacing={1} sx={{ flexWrap: "wrap", gap: 1, mb: 1 }}>
        <Chip
          size="small"
          label={`${batch.created_count.toLocaleString()} rows read`}
        />
        {batch.updated_count > 0 && (
          <Chip
            size="small"
            label={`${batch.updated_count.toLocaleString()} updated`}
          />
        )}
        {batch.warning_count > 0 && (
          <Chip
            size="small"
            color="warning"
            label={`${batch.warning_count.toLocaleString()} for review`}
          />
        )}
      </Stack>
      {tallies && <Tallies tallies={tallies} />}
    </Alert>
  );
}

/** Human labels for the importer's tally keys. */
const TALLY_LABELS: Record<string, string> = {
  blank_name: "no name provided",
  missing_national_id: "no national ID",
  malformed_national_id: "national ID not 8 characters",
  unusable_gender: "gender not recognised",
  unresolved_district: "district not resolved",
  unresolved_epa: "EPA not resolved",
  unresolved_section: "section not resolved",
  repeated_national_id: "national ID shared with another record",
  repeated_serial: "serial shared with another record",
  sheets: "sheets read",
  farmer_organisations: "farmer organisations",
};

function Tallies({ tallies }: { tallies: Record<string, number> }) {
  const shown = Object.entries(tallies).filter(
    ([, count]) => typeof count === "number" && count > 0,
  );
  if (shown.length === 0) return null;

  return (
    <Table size="small" sx={{ "& td": { border: 0, py: 0.25, fontSize: 12.5 } }}>
      <TableBody>
        {shown.map(([key, count]) => (
          <TableRow key={key}>
            <TableCell sx={{ pl: 0, width: 80, fontWeight: 600 }}>
              {count.toLocaleString()}
            </TableCell>
            <TableCell sx={{ color: "text.secondary" }}>
              {TALLY_LABELS[key] ?? key.replace(/_/g, " ")}
            </TableCell>
          </TableRow>
        ))}
      </TableBody>
    </Table>
  );
}

/**
 * The rows the import kept but could not make sense of.
 *
 * Kept, not dropped — that is the whole policy. A dropped row is a
 * beneficiary nobody ever goes looking for, so every one of these is in the
 * roster with its original values and a note saying what looked wrong.
 */
function Worklist({
  warnings,
  total,
  importId,
}: {
  warnings: ImportBatchError[];
  total: number;
  importId: string;
}) {
  return (
    <Box>
      <Typography sx={{ fontSize: 13.5, fontWeight: 700, mb: 0.5 }}>
        Rows requiring follow-up ({total.toLocaleString()})
      </Typography>
      <Typography sx={{ fontSize: 12, color: "text.secondary", mb: 1 }}>
        All of these rows were retained. No rows were removed or corrected;
        the original value is preserved on each row for reference.
      </Typography>

      <Box
        sx={{
          maxHeight: 240,
          overflow: "auto",
          border: "1px solid",
          borderColor: "divider",
          borderRadius: 1,
        }}
      >
        <Table size="small" stickyHeader>
          <TableBody>
            {warnings.map((warning) => (
              <TableRow key={warning.id}>
                <TableCell sx={{ width: 70, fontSize: 12, fontFamily: "monospace" }}>
                  {warning.row_number ?? "—"}
                </TableCell>
                <TableCell sx={{ width: 120, fontSize: 12, color: "text.secondary" }}>
                  {warning.column ?? ""}
                </TableCell>
                <TableCell sx={{ fontSize: 12.5 }}>{warning.message}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </Box>

      {total > warnings.length && (
        <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.75 }}>
          Showing the first {warnings.length.toLocaleString()}.{" "}
          <Link
            href={`/api/v1/imports/${importId}/errors/export`}
            target="_blank"
            rel="noreferrer"
          >
            Download all as a spreadsheet
          </Link>
          .
        </Typography>
      )}
    </Box>
  );
}
