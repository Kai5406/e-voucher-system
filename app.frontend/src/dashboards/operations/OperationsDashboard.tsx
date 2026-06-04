import { useEffect, useState } from "react";
import { Grid } from "@mui/material";
import { BarChart } from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import { getBreakdowns, getStats, type Stats, type StatsBreakdowns } from "../api";

const VALIDATION_ORDER = ["PENDING", "VALIDATED", "REJECTED", "DEREGISTERED"] as const;
const VALIDATION_LABEL: Record<(typeof VALIDATION_ORDER)[number], string> = {
  PENDING: "Pending",
  VALIDATED: "Validated",
  REJECTED: "Rejected",
  DEREGISTERED: "Deregistered",
};

export default function OperationsDashboard() {
  const [stats, setStats] = useState<Stats | null>(null);
  const [breakdowns, setBreakdowns] = useState<StatsBreakdowns | null>(null);

  useEffect(() => {
    void Promise.all([getStats(), getBreakdowns()]).then(([s, b]) => {
      setStats(s);
      setBreakdowns(b);
    });
  }, []);

  const districtChart = breakdowns
    ? {
        categories: breakdowns.groups_by_district.map((d) => d.district),
        series: [{ name: "Groups", data: breakdowns.groups_by_district.map((d) => d.count) }],
      }
    : { categories: [], series: [] };

  const validationChart = breakdowns
    ? {
        categories: VALIDATION_ORDER.map((k) => VALIDATION_LABEL[k]),
        series: [
          { name: "Farmers", data: VALIDATION_ORDER.map((k) => breakdowns.validation_status[k] ?? 0) },
        ],
      }
    : { categories: [], series: [] };

  const validatedCount = breakdowns?.validation_status.VALIDATED ?? 0;
  const pendingCount = breakdowns?.validation_status.PENDING ?? 0;

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Registered Farmers" value={stats?.registered_farmers ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Groups" value={stats?.total_groups ?? "—"} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Validated Farmers" value={validatedCount} />
      </Grid>
      <Grid item xs={12} sm={6} md={3}>
        <StatCard label="Pending Validation" value={pendingCount} />
      </Grid>

      <Grid item xs={12} md={6}>
        <ChartCard title="Groups by district" subtitle="Registered farmer groups per district.">
          <BarChart
            series={districtChart.series}
            categories={districtChart.categories}
            horizontal
            height={260}
          />
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={6}>
        <ChartCard title="Validation pipeline" subtitle="Where farmers sit in community validation.">
          <BarChart
            series={validationChart.series}
            categories={validationChart.categories}
            height={260}
          />
        </ChartCard>
      </Grid>
    </Grid>
  );
}
