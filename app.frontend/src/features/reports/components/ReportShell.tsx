import type { ReactNode } from "react";
import { Box, Stack, Typography } from "@mui/material";
import { useNavigate } from "react-router-dom";
import ArrowBackIcon from "@mui/icons-material/esm/ArrowBack";
import PageHeader from "../../../components/resource/PageHeader";
import ExportButton from "../../../components/resource/ExportButton";

interface ReportShellProps {
  /** Short report name for the breadcrumb (e.g. "District Reach"). */
  name: string;
  /**
   * Editorial headline — a complete sentence that answers the report's
   * question with the data ("Lilongwe leads with 2,341 registered farmers").
   * Pass `null` while loading; the shell will render a soft placeholder.
   */
  headline: ReactNode;
  /** Optional supporting line under the headline. */
  subhead?: ReactNode;
  /** Filter chips / dropdowns rendered to the right of the page header. */
  filters?: ReactNode;
  /** Body slot: primary visualization. */
  visualization: ReactNode;
  /** Body slot: drill-down table. */
  table: ReactNode;
  /** Optional accent color used as the left ribbon on the headline. */
  accent?: string;
  /**
   * Optional: trigger a brand-styled PDF export of this report. Adds an
   * "Export PDF" button to the page header. The PDF is a summary-only
   * artefact (headline + KPIs + leading items) — for full data use the
   * per-table CSV export.
   */
  onExportPdf?: () => Promise<void>;
}

export default function ReportShell({
  name,
  headline,
  subhead,
  filters,
  visualization,
  table,
  accent = "#006eb6",
  onExportPdf,
}: ReportShellProps) {
  const navigate = useNavigate();

  return (
    <>
      <PageHeader
        title={name}
        crumbs={[{ label: "Reports", to: "/reports" }, { label: name }]}
        actions={
          <Stack direction="row" spacing={1} alignItems="center">
            <Box
              onClick={() => navigate("/reports")}
              sx={{
                display: "inline-flex",
                alignItems: "center",
                gap: 0.5,
                fontSize: 12,
                fontWeight: 600,
                color: "text.secondary",
                cursor: "pointer",
                px: 1,
                py: 0.5,
                borderRadius: 1,
                "&:hover": { color: "primary.main", bgcolor: "rgba(0,110,182,0.06)" },
              }}
            >
              <ArrowBackIcon sx={{ fontSize: 14 }} />
              All reports
            </Box>
            {filters}
            {onExportPdf && (
              <ExportButton
                onExport={onExportPdf}
                label="Export PDF"
                successMessage="PDF ready. Check your downloads."
              />
            )}
          </Stack>
        }
      />

      <Box
        sx={{
          display: "flex",
          gap: 2,
          alignItems: "stretch",
          mb: 2.5,
          p: 2.5,
          borderRadius: 2,
          bgcolor: "background.paper",
          border: 1,
          borderColor: "divider",
        }}
      >
        <Box sx={{ width: 4, borderRadius: 2, bgcolor: accent, flexShrink: 0 }} />
        <Box sx={{ minWidth: 0 }}>
          <Typography
            sx={{
              fontFamily: '"Albert Sans", sans-serif',
              fontSize: { xs: 18, md: 22 },
              fontWeight: 700,
              lineHeight: 1.25,
              color: "text.primary",
            }}
          >
            {headline ?? (
              <Box component="span" sx={{ color: "text.disabled" }}>
                Loading…
              </Box>
            )}
          </Typography>
          {subhead && (
            <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 0.5 }}>
              {subhead}
            </Typography>
          )}
        </Box>
      </Box>

      <Box
        sx={{
          mb: 2.5,
          p: 2.5,
          borderRadius: 2,
          bgcolor: "background.paper",
          border: 1,
          borderColor: "divider",
        }}
      >
        {visualization}
      </Box>

      <Box
        sx={{
          borderRadius: 2,
          bgcolor: "background.paper",
          border: 1,
          borderColor: "divider",
          overflow: "hidden",
        }}
      >
        {table}
      </Box>
    </>
  );
}
