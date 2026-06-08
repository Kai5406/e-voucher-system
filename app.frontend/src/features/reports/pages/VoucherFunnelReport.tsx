import { useEffect, useState } from "react";
import {
  Box,
  CircularProgress,
  MenuItem,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import ReportShell from "../components/ReportShell";
import ReportDataTable, { type DataColumn } from "../components/ReportDataTable";
import { exportVoucherFunnelPdf, getVoucherFunnel } from "../api";
import type { FunnelPackageRow, VoucherFunnelReport as FunnelData } from "../types";
import { reports } from "../registry";

const SPEC = reports.find((r) => r.slug === "voucher-funnel")!;

function fmt(n: number): string {
  return n.toLocaleString();
}

function tint(hex: string, alpha: number): string {
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

interface FunnelStepProps {
  label: string;
  count: number;
  share: number;
  delta: number | null;
  accent: string;
}

function FunnelStep({ label, count, share, delta, accent }: FunnelStepProps) {
  return (
    <Box sx={{ position: "relative" }}>
      <Box
        sx={{
          height: 84,
          borderRadius: 1.5,
          bgcolor: tint(accent, 0.08),
          border: 1,
          borderColor: tint(accent, 0.25),
          display: "flex",
          flexDirection: "column",
          justifyContent: "center",
          alignItems: "center",
          px: 2,
          position: "relative",
          overflow: "hidden",
        }}
      >
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            inset: 0,
            background: `linear-gradient(180deg, ${tint(accent, 0.18)} 0%, transparent 100%)`,
            opacity: Math.max(0.25, share),
            pointerEvents: "none",
          }}
        />
        <Typography
          sx={{
            fontFamily: '"Albert Sans", sans-serif',
            fontSize: 28,
            fontWeight: 800,
            color: accent,
            lineHeight: 1,
            position: "relative",
          }}
        >
          {fmt(count)}
        </Typography>
        <Typography
          sx={{
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.secondary",
            mt: 0.75,
            position: "relative",
          }}
        >
          {label}
        </Typography>
      </Box>
      {delta !== null && (
        <Typography
          sx={{
            mt: 0.75,
            textAlign: "center",
            fontSize: 11.5,
            fontWeight: 700,
            color: delta < 0 ? "error.main" : "success.main",
          }}
        >
          {delta < 0 ? `${delta}` : `+${delta}`}{" "}
          <Box component="span" sx={{ color: "text.disabled", fontWeight: 500 }}>
            from previous stage
          </Box>
        </Typography>
      )}
    </Box>
  );
}

export default function VoucherFunnelReport() {
  const [data, setData] = useState<FunnelData | null>(null);
  const [loading, setLoading] = useState(true);
  const [seasonId, setSeasonId] = useState<string>("");
  const [packageType, setPackageType] = useState<string>("");

  const load = (s: string, p: string) => {
    setLoading(true);
    void getVoucherFunnel({ season_id: s || null, package_type: p || null })
      .then(setData)
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    load(seasonId, packageType);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [seasonId, packageType]);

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

  const { stages, by_package_type: byType, filters } = data;
  const top = stages[0]?.count ?? 0;
  const final = stages[stages.length - 1]?.count ?? 0;
  const conversion = top > 0 ? Math.round((final / top) * 100) : 0;
  const headline =
    top > 0
      ? `${fmt(top)} farmers entered the funnel — ${fmt(final)} reached redemption (${conversion}% end-to-end).`
      : `No registered farmers yet — the funnel is empty.`;
  const subhead =
    packageType || seasonId
      ? `Filtered${seasonId ? ` to ${filters.seasons.find((s) => s.id === seasonId)?.name ?? "season"}` : ""}${packageType ? ` · ${packageType.toLowerCase()} package only` : ""}.`
      : "Across all seasons and package types.";

  const filterControls = (
    <Stack direction="row" spacing={1}>
      <TextField
        select
        size="small"
        label="Season"
        value={seasonId}
        onChange={(e) => setSeasonId(e.target.value)}
        sx={{ minWidth: 160 }}
      >
        <MenuItem value="">All seasons</MenuItem>
        {filters.seasons.map((s) => (
          <MenuItem key={s.id} value={s.id}>
            {s.name}
            {s.is_active && (
              <Box component="span" sx={{ ml: 1, color: "success.main", fontSize: 11 }}>
                · active
              </Box>
            )}
          </MenuItem>
        ))}
      </TextField>
      <TextField
        select
        size="small"
        label="Package type"
        value={packageType}
        onChange={(e) => setPackageType(e.target.value)}
        sx={{ minWidth: 150 }}
      >
        <MenuItem value="">All packages</MenuItem>
        {filters.package_types.map((p) => (
          <MenuItem key={p} value={p} sx={{ textTransform: "capitalize" }}>
            {p.toLowerCase()}
          </MenuItem>
        ))}
      </TextField>
    </Stack>
  );

  const columns: DataColumn<FunnelPackageRow>[] = [
    {
      key: "type",
      header: "Package type",
      render: (r) => (
        <Box sx={{ textTransform: "capitalize" }}>{r.package_type.toLowerCase()}</Box>
      ),
      csv: (r) => r.package_type,
    },
    { key: "issued", header: "Issued", align: "right", render: (r) => fmt(r.issued), csv: (r) => r.issued },
    {
      key: "redeemed",
      header: "Redeemed",
      align: "right",
      render: (r) => fmt(r.redeemed),
      csv: (r) => r.redeemed,
    },
    {
      key: "rate",
      header: "Redemption rate",
      align: "right",
      render: (r) => `${r.redemption_rate}%`,
      csv: (r) => r.redemption_rate,
    },
  ];

  return (
    <ReportShell
      name={SPEC.name}
      accent={SPEC.accent}
      headline={headline}
      subhead={subhead}
      filters={filterControls}
      onExportPdf={() => exportVoucherFunnelPdf({ season_id: seasonId, package_type: packageType })}
      visualization={
        <Box
          sx={{
            display: "grid",
            gridTemplateColumns: { xs: "1fr", md: `repeat(${stages.length}, 1fr)` },
            gap: 2,
          }}
        >
          {stages.map((s, i) => {
            const prev = i > 0 ? stages[i - 1].count : null;
            const delta = prev === null ? null : s.count - prev;
            const share = top > 0 ? s.count / top : 0;
            return (
              <FunnelStep
                key={s.key}
                label={s.label}
                count={s.count}
                share={share}
                delta={delta}
                accent={SPEC.accent}
              />
            );
          })}
        </Box>
      }
      table={
        <ReportDataTable
          title="Breakdown by package type"
          caption="Within the current season filter."
          rows={byType}
          columns={columns}
          rowKey={(r) => r.package_type}
          exportFilename="voucher-funnel-by-package"
        />
      }
    />
  );
}
