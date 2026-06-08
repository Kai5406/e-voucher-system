import { useEffect, useState } from "react";
import { Box, CircularProgress, Typography } from "@mui/material";
import BarChart from "../../../components/charts/BarChart";
import ReportShell from "../components/ReportShell";
import ReportDataTable, { type DataColumn } from "../components/ReportDataTable";
import { exportDistrictReachPdf, getDistrictReach } from "../api";
import type { DistrictReachReport as DistrictReachData, DistrictReachRow } from "../types";
import { reports } from "../registry";

const SPEC = reports.find((r) => r.slug === "district-reach")!;

function fmt(n: number): string {
  return n.toLocaleString();
}

export default function DistrictReachReport() {
  const [data, setData] = useState<DistrictReachData | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    void getDistrictReach()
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

  const { totals, leading, rows } = data;
  const sorted = [...rows].sort((a, b) => b.farmers - a.farmers);
  const headline =
    leading && leading.farmers > 0
      ? `${fmt(totals.farmers)} farmers reached across ${totals.districts} districts — ${leading.district} leads with ${fmt(leading.farmers)} registered.`
      : `No farmers registered yet across any district.`;
  const subhead = `${fmt(totals.issued)} vouchers issued · ${fmt(totals.redeemed)} redeemed · ${totals.redemption_rate}% overall redemption rate.`;

  const columns: DataColumn<DistrictReachRow>[] = [
    { key: "district", header: "District", render: (r) => r.district, csv: (r) => r.district },
    { key: "groups", header: "Groups", align: "right", render: (r) => fmt(r.groups), csv: (r) => r.groups },
    { key: "farmers", header: "Farmers", align: "right", render: (r) => fmt(r.farmers), csv: (r) => r.farmers },
    { key: "issued", header: "Issued", align: "right", render: (r) => fmt(r.issued), csv: (r) => r.issued },
    { key: "redeemed", header: "Redeemed", align: "right", render: (r) => fmt(r.redeemed), csv: (r) => r.redeemed },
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
      onExportPdf={exportDistrictReachPdf}
      visualization={
        sorted.length === 0 ? (
          <Box sx={{ p: 4, color: "text.disabled", textAlign: "center", fontSize: 13 }}>
            No district data yet.
          </Box>
        ) : (
          <BarChart
            horizontal
            height={Math.max(220, sorted.length * 36 + 60)}
            categories={sorted.map((r) => r.district)}
            series={[
              { name: "Farmers", data: sorted.map((r) => r.farmers), color: SPEC.accent },
              { name: "Redeemed", data: sorted.map((r) => r.redeemed), color: "#f9a825" },
            ]}
            valueFormatter={(v) => (v == null ? "—" : fmt(v))}
            ariaLabel="Farmers and redemptions per district"
          />
        )
      }
      table={
        <ReportDataTable
          title="District-by-district breakdown"
          caption="Sorted alphabetically. Export includes all columns."
          rows={[...rows].sort((a, b) => a.district.localeCompare(b.district))}
          columns={columns}
          rowKey={(r) => r.district}
          exportFilename="district-reach"
        />
      }
    />
  );
}
