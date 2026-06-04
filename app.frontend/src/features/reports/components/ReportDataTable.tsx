import { useMemo } from "react";
import {
  Box,
  Button,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableRow,
  Typography,
} from "@mui/material";
import DownloadIcon from "@mui/icons-material/esm/Download";

export interface DataColumn<Row> {
  key: string;
  header: string;
  align?: "left" | "right";
  width?: number | string;
  /** Cell renderer for display. */
  render: (row: Row) => React.ReactNode;
  /** Plain string emitted into the CSV export. Defaults to `render` stringified. */
  csv?: (row: Row) => string | number | null;
}

interface ReportDataTableProps<Row> {
  title: string;
  /** Optional sentence describing what's in the table. */
  caption?: string;
  rows: Row[];
  columns: DataColumn<Row>[];
  /** Stable per-row key. */
  rowKey: (row: Row) => string;
  /** Filename for the CSV download (without extension). */
  exportFilename: string;
  emptyMessage?: string;
}

function csvCell(value: string | number | null | undefined): string {
  if (value === null || value === undefined) return "";
  const s = String(value);
  if (/[",\n]/.test(s)) return `"${s.replace(/"/g, '""')}"`;
  return s;
}

function buildCsv<Row>(rows: Row[], columns: DataColumn<Row>[]): string {
  const headers = columns.map((c) => csvCell(c.header)).join(",");
  const lines = rows.map((row) =>
    columns
      .map((c) => csvCell(c.csv ? c.csv(row) : extractText(c.render(row))))
      .join(","),
  );
  return [headers, ...lines].join("\n");
}

/** Loose fallback when no explicit `csv` provided — only safe for primitives. */
function extractText(value: React.ReactNode): string {
  if (value === null || value === undefined) return "";
  if (typeof value === "string" || typeof value === "number") return String(value);
  return "";
}

function downloadCsv(filename: string, csv: string) {
  const blob = new Blob(["﻿", csv], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = `${filename}.csv`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

export default function ReportDataTable<Row>({
  title,
  caption,
  rows,
  columns,
  rowKey,
  exportFilename,
  emptyMessage = "No data for the current filters.",
}: ReportDataTableProps<Row>) {
  const csv = useMemo(() => buildCsv(rows, columns), [rows, columns]);

  return (
    <Box>
      <Stack
        direction="row"
        alignItems="center"
        justifyContent="space-between"
        sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider" }}
      >
        <Box>
          <Typography
            sx={{
              fontSize: 11.5,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
            }}
          >
            {title}
          </Typography>
          {caption && (
            <Typography sx={{ fontSize: 12, color: "text.disabled", mt: 0.25 }}>{caption}</Typography>
          )}
        </Box>
        <Button
          size="small"
          variant="outlined"
          color="inherit"
          startIcon={<DownloadIcon sx={{ fontSize: 14 }} />}
          disabled={rows.length === 0}
          onClick={() => downloadCsv(exportFilename, csv)}
          sx={{ fontSize: 12 }}
        >
          Export CSV
        </Button>
      </Stack>
      <Box sx={{ overflowX: "auto" }}>
        <Table
          size="small"
          sx={{
            "& th": {
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.4,
              textTransform: "uppercase",
              color: "text.secondary",
              borderBottom: 1,
              borderColor: "divider",
              whiteSpace: "nowrap",
            },
            "& td": { fontSize: 13, borderBottom: 1, borderColor: "divider" },
            "& tr:last-of-type td": { borderBottom: 0 },
          }}
        >
          <TableHead>
            <TableRow>
              {columns.map((c) => (
                <TableCell key={c.key} align={c.align ?? "left"} sx={{ width: c.width }}>
                  {c.header}
                </TableCell>
              ))}
            </TableRow>
          </TableHead>
          <TableBody>
            {rows.length === 0 ? (
              <TableRow>
                <TableCell
                  colSpan={columns.length}
                  align="center"
                  sx={{ color: "text.disabled", py: 4 }}
                >
                  {emptyMessage}
                </TableCell>
              </TableRow>
            ) : (
              rows.map((row) => (
                <TableRow key={rowKey(row)} hover>
                  {columns.map((c) => (
                    <TableCell key={c.key} align={c.align ?? "left"}>
                      {c.render(row)}
                    </TableCell>
                  ))}
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </Box>
    </Box>
  );
}
