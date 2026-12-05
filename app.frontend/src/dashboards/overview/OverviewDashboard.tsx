import { Alert, Grid, Skeleton } from "@mui/material";
import {
  BarChart,
  SegmentedBar,
  VALIDATION_MEANING,
  VOUCHER_MEANING,
  toneForShare,
} from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import GenderSplit from "../components/GenderSplit";
import { count, percent, segmentsFrom, useProgrammeStats } from "../useProgrammeStats";

export default function OverviewDashboard() {
  const { stats, breakdowns, error } = useProgrammeStats();
  if (error) return <Alert severity="error">{error}</Alert>;

  const validated = breakdowns?.validation_status.VALIDATED ?? 0;
  const farmers = stats?.registered_farmers ?? 0;
  const issued = stats?.vouchers_issued ?? 0;
  const redeemed = stats?.vouchers_redeemed ?? 0;
  const rate = stats?.redemption_rate ?? 0;

  const districts = [...(breakdowns?.groups_by_district ?? [])].sort((a, b) => b.count - a.count);

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Farmers registered"
          value={count(stats?.registered_farmers)}
          hint={stats && breakdowns ? `${validated.toLocaleString()} validated · ${percent(validated, farmers)}%` : undefined}
          to="/farmers"
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard label="Groups" value={count(stats?.total_groups)} hint="Clubs, cooperatives and FOs" to="/groups" />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Vouchers issued"
          value={count(stats?.vouchers_issued)}
          hint={stats ? `${Math.max(0, issued - redeemed).toLocaleString()} not yet redeemed` : undefined}
          to="/vouchers"
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Redemption rate"
          value={stats ? `${rate}%` : null}
          tone={stats ? toneForShare(rate, { good: 80, warning: 40 }) : undefined}
          meter={stats ? rate : undefined}
          hint={stats ? `${redeemed.toLocaleString()} of ${issued.toLocaleString()} vouchers` : undefined}
          to="/redemptions"
        />
      </Grid>

      <Grid item xs={12} md={6}>
        <ChartCard title="Vouchers by status" subtitle="Where every issued voucher is in its life.">
          {breakdowns ? (
            <SegmentedBar ariaLabel="Vouchers by status" segments={segmentsFrom(breakdowns.voucher_status, VOUCHER_MEANING)} />
          ) : (
            <Skeleton variant="rounded" height={160} />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={6}>
        <ChartCard title="Farmers by validation" subtitle="The community validation pipeline.">
          {breakdowns ? (
            <SegmentedBar
              ariaLabel="Farmers by validation"
              segments={segmentsFrom(breakdowns.validation_status, VALIDATION_MEANING)}
            />
          ) : (
            <Skeleton variant="rounded" height={160} />
          )}
        </ChartCard>
      </Grid>

      <Grid item xs={12} md={6}>
        <ChartCard title="Registered farmers by gender" subtitle="Everybody on the register.">
          {breakdowns ? (
            <GenderSplit counts={breakdowns.farmers_by_gender} ariaLabel="Registered farmers by gender" />
          ) : (
            <Skeleton variant="rounded" height={180} />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={6}>
        <ChartCard title="Collected by gender" subtitle="People who have collected all or part of a voucher.">
          {breakdowns ? (
            <GenderSplit counts={breakdowns.redeemed_by_gender} ariaLabel="Collected by gender" />
          ) : (
            <Skeleton variant="rounded" height={180} />
          )}
        </ChartCard>
      </Grid>

      <Grid item xs={12}>
        <ChartCard title="Groups by district" subtitle="Registered groups, largest first.">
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
