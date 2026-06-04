import { useEffect, useState } from "react";
import { Grid } from "@mui/material";
import { BarChart, GaugeChart, PieChart } from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import { getBreakdowns, getStats, type Stats, type StatsBreakdowns } from "../api";

const VOUCHER_STATUS_ORDER = ["ISSUED", "REDEEMED", "CANCELLED", "EXPIRED"] as const;

export default function OverviewDashboard() {
  const [stats, setStats] = useState<Stats | null>(null);
  const [breakdowns, setBreakdowns] = useState<StatsBreakdowns | null>(null);

  useEffect(() => {
    void Promise.all([getStats(), getBreakdowns()]).then(([s, b]) => {
      setStats(s);
      setBreakdowns(b);
    });
  }, []);

  const voucherStatusData = breakdowns
    ? VOUCHER_STATUS_ORDER.filter((k) => (breakdowns.voucher_status[k] ?? 0) > 0).map((k) => ({
        label: k.charAt(0) + k.slice(1).toLowerCase(),
        value: breakdowns.voucher_status[k] ?? 0,
      }))
    : [];

  const districtData = breakdowns
    ? {
        categories: breakdowns.groups_by_district.map((d) => d.district),
        series: [{ name: "Groups", data: breakdowns.groups_by_district.map((d) => d.count) }],
      }
    : { categories: [], series: [] };

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Registered Farmers" value={stats?.registered_farmers ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Groups Registered" value={stats?.total_groups ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Vouchers Issued" value={stats?.vouchers_issued ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Vouchers Redeemed" value={stats?.vouchers_redeemed ?? "—"} />
      </Grid>

      <Grid item xs={12} md={4}>
        <ChartCard title="Redemption rate" subtitle="Across all issued vouchers.">
          <GaugeChart
            value={stats?.redemption_rate ?? 0}
            label="Redeemed of issued"
            thresholds={{ warning: 40, danger: 20 }}
          />
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={4}>
        <ChartCard title="Voucher status" subtitle="Lifecycle breakdown.">
          <PieChart data={voucherStatusData} donut height={240} />
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={4}>
        <ChartCard title="Groups by district" subtitle="Registered groups across SAPP II districts.">
          <BarChart
            series={districtData.series}
            categories={districtData.categories}
            horizontal
            height={240}
          />
        </ChartCard>
      </Grid>
    </Grid>
  );
}
