import { Alert, Grid, Skeleton } from "@mui/material";
import { BarChart, SegmentedBar, VALIDATION_MEANING } from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import { count, percent, segmentsFrom, useProgrammeStats } from "../useProgrammeStats";

export default function OperationsDashboard() {
  const { stats, breakdowns, error } = useProgrammeStats();
  if (error) return <Alert severity="error">{error}</Alert>;

  const v = breakdowns?.validation_status;
  const farmers = stats?.registered_farmers ?? 0;
  const validated = v?.VALIDATED ?? 0;
  const pending = v?.PENDING ?? 0;
  const rejected = v?.REJECTED ?? 0;
  const districts = [...(breakdowns?.groups_by_district ?? [])].sort((a, b) => b.count - a.count);

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard label="Farmers registered" value={count(stats?.registered_farmers)} hint={stats ? `in ${(stats.total_groups ?? 0).toLocaleString()} groups` : undefined} to="/farmers" />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Validated"
          value={count(v?.VALIDATED)}
          tone={v ? "good" : undefined}
          meter={v && stats ? percent(validated, farmers) : undefined}
          hint={v && stats ? `${percent(validated, farmers)}% of registered` : undefined}
          to="/farmers?f_validation_status=VALIDATED"
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Waiting for validation"
          value={count(v?.PENDING)}
          tone={v ? "progress" : undefined}
          hint={v ? (pending === 0 ? "Nobody is waiting" : "Open the list to validate") : undefined}
          to="/farmers?f_validation_status=PENDING"
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Rejected"
          value={count(v?.REJECTED)}
          tone={v ? (rejected === 0 ? "good" : "critical") : undefined}
          hint={v ? `${percent(rejected, farmers)}% of registered` : undefined}
          to="/farmers?f_validation_status=REJECTED"
        />
      </Grid>

      <Grid item xs={12} md={5}>
        <ChartCard title="Validation pipeline" subtitle="Farmers by community validation status.">
          {breakdowns ? (
            <SegmentedBar ariaLabel="Validation pipeline" segments={segmentsFrom(breakdowns.validation_status, VALIDATION_MEANING)} />
          ) : (
            <Skeleton variant="rounded" height={160} />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={7}>
        <ChartCard title="Groups by district" subtitle="Registered farmer groups, largest first.">
          {breakdowns ? (
            <BarChart
              ariaLabel="Groups by district"
              horizontal
              height={Math.max(140, districts.length * 32 + 52)}
              categories={districts.map((d) => d.district)}
              series={[{ name: "Groups", data: districts.map((d) => d.count) }]}
            />
          ) : (
            <Skeleton variant="rounded" height={220} />
          )}
        </ChartCard>
      </Grid>
    </Grid>
  );
}
