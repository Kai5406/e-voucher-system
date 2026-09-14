import { useEffect, useState } from "react";
import { Box, Chip, CircularProgress, Stack, Typography } from "@mui/material";
import ReportShell from "../components/ReportShell";
import ReportDataTable, { type DataColumn } from "../components/ReportDataTable";
import { exportDealerScorecardPdf, getDealerScorecard } from "../api";
import type { DealerScorecardReport as DealerData, DealerScorecardRow } from "../types";
import { reports } from "../registry";

const SPEC = reports.find((r) => r.slug === "dealer-scorecard")!;

function fmt(n: number): string {
  return n.toLocaleString();
}

function formatDate(value: string | null): string {
  if (!value) return "—";
  try {
    return new Date(value).toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" });
  } catch {
    return value;
  }
}

const ACC_COLOR: Record<string, "success" | "warning" | "error" | "default"> = {
  ACCREDITED: "success",
  PENDING: "warning",
  REVOKED: "error",
};

export default function DealerScorecardReport() {
  const [data, setData] = useState<DealerData | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    void getDealerScorecard()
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

  const { totals, top, rows } = data;
  const headline =
    totals.redemptions > 0 && top
      ? `${fmt(totals.dealers)} dealers handed over ${fmt(totals.redemptions)} inputs on ${fmt(totals.vouchers)} vouchers — ${top.shop_name} leads with ${fmt(top.redemptions)}.`
      : `${fmt(totals.dealers)} dealers registered — no redemptions yet.`;
  const subhead = "Ranked by inputs handed over across all seasons. Every input is one transaction.";

  const max = rows[0]?.redemptions ?? 0;
  const sorted = [...rows];

  const columns: DataColumn<DealerScorecardRow>[] = [
    {
      key: "shop_name",
      header: "Shop",
      render: (r) => (
        <Box sx={{ lineHeight: 1.25 }}>
          <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{r.shop_name}</Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}>
            {r.shop_code}
          </Typography>
        </Box>
      ),
      csv: (r) => `${r.shop_name} (${r.shop_code})`,
    },
    { key: "district", header: "District", render: (r) => r.district, csv: (r) => r.district },
    {
      key: "accreditation",
      header: "Status",
      render: (r) => (
        <Chip
          size="small"
          label={r.accreditation_status.toLowerCase()}
          color={ACC_COLOR[r.accreditation_status] ?? "default"}
          sx={{ fontSize: 11, height: 22, textTransform: "capitalize" }}
        />
      ),
      csv: (r) => r.accreditation_status,
    },
    {
      key: "vouchers",
      header: "Vouchers",
      align: "right",
      render: (r) => (
        <Typography sx={{ fontSize: 13, fontVariantNumeric: "tabular-nums", color: "text.secondary" }}>
          {fmt(r.vouchers)}
        </Typography>
      ),
      csv: (r) => r.vouchers,
    },
    {
      key: "redemptions",
      header: "Inputs handed over",
      align: "right",
      render: (r) => {
        const pct = max > 0 ? Math.max(2, Math.round((r.redemptions / max) * 100)) : 0;
        return (
          <Stack alignItems="flex-end" gap={0.5}>
            <Typography sx={{ fontSize: 13, fontWeight: 700, fontVariantNumeric: "tabular-nums" }}>
              {fmt(r.redemptions)}
            </Typography>
            <Box
              sx={{
                width: 120,
                height: 4,
                borderRadius: 2,
                bgcolor: "rgba(21,101,192,0.08)",
                position: "relative",
              }}
            >
              <Box
                sx={{
                  position: "absolute",
                  inset: 0,
                  width: `${pct}%`,
                  borderRadius: 2,
                  bgcolor: SPEC.accent,
                  transition: "width .2s ease",
                }}
              />
            </Box>
          </Stack>
        );
      },
      csv: (r) => r.redemptions,
    },
    {
      key: "first",
      header: "First redemption",
      render: (r) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {formatDate(r.first_redemption)}
        </Typography>
      ),
      csv: (r) => r.first_redemption ?? "",
    },
    {
      key: "last",
      header: "Last redemption",
      render: (r) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {formatDate(r.last_redemption)}
        </Typography>
      ),
      csv: (r) => r.last_redemption ?? "",
    },
  ];

  return (
    <ReportShell
      name={SPEC.name}
      accent={SPEC.accent}
      headline={headline}
      subhead={subhead}
      onExportPdf={exportDealerScorecardPdf}
      visualization={
        sorted.length === 0 ? (
          <Box sx={{ p: 4, color: "text.disabled", textAlign: "center", fontSize: 13 }}>
            No dealers registered yet.
          </Box>
        ) : (
          <Stack spacing={1}>
            {sorted.slice(0, 8).map((r, i) => {
              const pct = max > 0 ? Math.max(2, Math.round((r.redemptions / max) * 100)) : 0;
              return (
                <Stack key={r.id} direction="row" alignItems="center" gap={1.5}>
                  <Box
                    sx={{
                      width: 22,
                      height: 22,
                      borderRadius: "50%",
                      bgcolor: i === 0 ? SPEC.accent : "rgba(21,101,192,0.08)",
                      color: i === 0 ? "#fff" : SPEC.accent,
                      display: "grid",
                      placeItems: "center",
                      fontSize: 11,
                      fontWeight: 800,
                      flexShrink: 0,
                    }}
                  >
                    {i + 1}
                  </Box>
                  <Box sx={{ flex: 1, minWidth: 0 }}>
                    <Stack direction="row" alignItems="center" justifyContent="space-between" gap={1}>
                      <Typography sx={{ fontSize: 13, fontWeight: 600, overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>
                        {r.shop_name}
                      </Typography>
                      <Typography sx={{ fontSize: 13, fontWeight: 700, fontVariantNumeric: "tabular-nums" }}>
                        {fmt(r.redemptions)}
                      </Typography>
                    </Stack>
                    <Box
                      sx={{
                        mt: 0.5,
                        height: 6,
                        borderRadius: 3,
                        bgcolor: "rgba(21,101,192,0.08)",
                        position: "relative",
                      }}
                    >
                      <Box
                        sx={{
                          position: "absolute",
                          inset: 0,
                          width: `${pct}%`,
                          borderRadius: 3,
                          bgcolor: SPEC.accent,
                        }}
                      />
                    </Box>
                  </Box>
                </Stack>
              );
            })}
            {sorted.length > 8 && (
              <Typography sx={{ fontSize: 12, color: "text.disabled", textAlign: "center", pt: 1 }}>
                Showing top 8 of {sorted.length}. Full list in the table below.
              </Typography>
            )}
          </Stack>
        )
      }
      table={
        <ReportDataTable
          title="All dealers"
          caption="Ranked by redemption volume."
          rows={sorted}
          columns={columns}
          rowKey={(r) => r.id}
          exportFilename="dealer-scorecard"
        />
      }
    />
  );
}
