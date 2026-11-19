import { useEffect, useState } from "react";
import { Box, CircularProgress, Typography } from "@mui/material";
import BarChart from "../../../components/charts/BarChart";
import ReportShell from "../components/ReportShell";
import ReportDataTable, { type DataColumn } from "../components/ReportDataTable";
import { exportValidationPipelinePdf, getValidationPipeline } from "../api";
import type {
  ValidationPipelineReport as ValidationData,
  ValidationPipelineRow,
} from "../types";
import { reports } from "../registry";

const SPEC = reports.find((r) => r.slug === "validation-pipeline")!;

function fmt(n: number): string {
  return n.toLocaleString();
}

const STATUS_COLORS = {
  // PMU, November 2026: pending blue, validated green, rejected red.
  pending: "#0288d1",
  validated: "#2e7d32",
  rejected: "#c62828",
  deregistered: "#9e9e9e",
};

export default function ValidationPipelineReport() {
  const [data, setData] = useState<ValidationData | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    void getValidationPipeline()
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading && !data) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  if (!data) {
    return <Typography color="text.secondary">Could not load the report.</Typography>;
  }

  const { totals, rows } = data;
  const pendingShare = totals.total > 0 ? Math.round((totals.pending / totals.total) * 100) : 0;
  const validatedShare = totals.total > 0 ? Math.round((totals.validated / totals.total) * 100) : 0;
  const headline =
    totals.total > 0
      ? `${fmt(totals.validated)} farmers validated out of ${fmt(totals.total)} — ${pendingShare}% still pending review.`
      : `No farmers registered yet — nothing to validate.`;
  const subhead = `${validatedShare}% validated · ${pendingShare}% pending · ${
    totals.total > 0 ? Math.round((totals.rejected / totals.total) * 100) : 0
  }% rejected.`;

  const sorted = [...rows].sort((a, b) => b.pending - a.pending);

  const columns: DataColumn<ValidationPipelineRow>[] = [
    { key: "district", header: "District", render: (r) => r.district, csv: (r) => r.district },
    { key: "pending", header: "Pending", align: "right", render: (r) => fmt(r.pending), csv: (r) => r.pending },
    {
      key: "validated",
      header: "Validated",
      align: "right",
      render: (r) => fmt(r.validated),
      csv: (r) => r.validated,
    },
    {
      key: "rejected",
      header: "Rejected",
      align: "right",
      render: (r) => fmt(r.rejected),
      csv: (r) => r.rejected,
    },
    {
      key: "dereg",
      header: "Deregistered",
      align: "right",
      render: (r) => fmt(r.deregistered),
      csv: (r) => r.deregistered,
    },
    { key: "total", header: "Total", align: "right", render: (r) => fmt(r.total), csv: (r) => r.total },
  ];

  return (
    <ReportShell
      name={SPEC.name}
      accent={SPEC.accent}
      headline={headline}
      subhead={subhead}
      onExportPdf={exportValidationPipelinePdf}
      visualization={
        sorted.length === 0 ? (
          <Box sx={{ p: 4, color: "text.disabled", textAlign: "center", fontSize: 13 }}>
            No districts have any registered farmers yet.
          </Box>
        ) : (
          <BarChart
            stacked
            height={Math.max(240, sorted.length * 36 + 60)}
            horizontal
            categories={sorted.map((r) => r.district)}
            series={[
              { name: "Validated", data: sorted.map((r) => r.validated), color: STATUS_COLORS.validated },
              { name: "Pending", data: sorted.map((r) => r.pending), color: STATUS_COLORS.pending },
              { name: "Rejected", data: sorted.map((r) => r.rejected), color: STATUS_COLORS.rejected },
              { name: "Deregistered", data: sorted.map((r) => r.deregistered), color: STATUS_COLORS.deregistered },
            ]}
            valueFormatter={(v) => (v == null ? "—" : fmt(v))}
            ariaLabel="Validation status counts per district"
          />
        )
      }
      table={
        <ReportDataTable
          title="District-by-district status"
          caption="Sorted alphabetically. Largest pending backlogs appear first in the chart."
          rows={[...rows].sort((a, b) => a.district.localeCompare(b.district))}
          columns={columns}
          rowKey={(r) => r.district}
          exportFilename="validation-pipeline"
        />
      }
    />
  );
}
