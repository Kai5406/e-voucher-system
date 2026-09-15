import { useEffect, useState } from "react";
import { Grid } from "@mui/material";
import { BarChart, PieChart } from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import { getBreakdowns, getStats, type Stats, type StatsBreakdowns } from "../api";
import { PACKAGE_TYPE_LABELS, type PackageType } from "../../features/packages/types";

export default function VouchersDashboard() {
  const [stats, setStats] = useState<Stats | null>(null);
  const [breakdowns, setBreakdowns] = useState<StatsBreakdowns | null>(null);

  useEffect(() => {
    void Promise.all([getStats(), getBreakdowns()]).then(([s, b]) => {
      setStats(s);
      setBreakdowns(b);
    });
  }, []);

  const voucherTypesData = breakdowns
    ? Object.entries(breakdowns.voucher_types).map(([type, count]) => ({
        label: PACKAGE_TYPE_LABELS[type as PackageType] ?? type,
        value: count,
      }))
    : [];

  const allocationData = breakdowns
    ? (["FULL", "PARTIAL", "NONE"] as const).map((key) => ({
        label: key === "FULL" ? "Full" : key === "PARTIAL" ? "Partial" : "None",
        value: breakdowns.allocation_status[key] ?? 0,
      }))
    : [];

  const issuedRedeemed = breakdowns
    ? {
        categories: ["Vouchers"],
        series: [
          { name: "Issued", data: [stats?.vouchers_issued ?? 0] },
          { name: "Redeemed", data: [stats?.vouchers_redeemed ?? 0] },
        ],
      }
    : { categories: [], series: [] };

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Vouchers Issued" value={stats?.vouchers_issued ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Vouchers Redeemed" value={stats?.vouchers_redeemed ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Redemption Rate" value={stats ? `${stats.redemption_rate}%` : "—"} filled />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Validated Farmers" value={breakdowns?.validation_status.VALIDATED ?? "—"} />
      </Grid>

      <Grid item xs={12} md={4}>
        <ChartCard title="Voucher types" subtitle="Across issued and redeemed vouchers.">
          <PieChart data={voucherTypesData} donut height={240} />
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={4}>
        <ChartCard
          title="Farmer allocation"
          subtitle="Coverage among validated farmers in the active season."
        >
          <PieChart data={allocationData} donut height={240} />
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={4}>
        <ChartCard title="Issued vs Redeemed">
          <BarChart series={issuedRedeemed.series} categories={issuedRedeemed.categories} height={240} />
        </ChartCard>
      </Grid>
    </Grid>
  );
}
