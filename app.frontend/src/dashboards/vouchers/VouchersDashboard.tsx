import { Alert, Grid, Skeleton } from "@mui/material";
import {
  ALLOCATION_MEANING,
  SegmentedBar,
  VOUCHER_MEANING,
  toneForShare,
  useChartPalette,
} from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import GenderSplit from "../components/GenderSplit";
import { count, percent, segmentsFrom, useProgrammeStats } from "../useProgrammeStats";
import { PACKAGE_TYPE_LABELS, type PackageType } from "../../features/packages/types";

/** Package types are names, not states: they take series colours in a fixed order. */
const PACKAGE_ORDER: PackageType[] = ["FERTILIZER", "SEEDS", "PESTICIDES", "COMBO"];

export default function VouchersDashboard() {
  const { stats, breakdowns, error } = useProgrammeStats();
  const palette = useChartPalette();
  if (error) return <Alert severity="error">{error}</Alert>;

  const issued = stats?.vouchers_issued ?? 0;
  const redeemed = stats?.vouchers_redeemed ?? 0;
  const rate = stats?.redemption_rate ?? 0;
  const allocation = breakdowns?.allocation_status;
  const validated = allocation ? allocation.FULL + allocation.PARTIAL + allocation.NONE : 0;
  const notAllocated = allocation?.NONE ?? 0;

  const types = breakdowns?.voucher_types ?? {};
  // Known types first, in a fixed order, so a type keeps its colour; any
  // other type after them.
  const typeKeys = [...PACKAGE_ORDER.filter((t) => t in types), ...Object.keys(types).filter((t) => !PACKAGE_ORDER.includes(t as PackageType))];

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard label="Vouchers issued" value={count(stats?.vouchers_issued)} to="/vouchers" />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Vouchers redeemed"
          value={count(stats?.vouchers_redeemed)}
          hint={stats ? `${Math.max(0, issued - redeemed).toLocaleString()} still to collect` : undefined}
          to="/redemptions"
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Redemption rate"
          value={stats ? `${rate}%` : null}
          tone={stats ? toneForShare(rate, { good: 80, warning: 40 }) : undefined}
          meter={stats ? rate : undefined}
          hint={stats ? `${redeemed.toLocaleString()} of ${issued.toLocaleString()}` : undefined}
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Validated, nothing allocated"
          value={count(allocation?.NONE)}
          tone={allocation ? (notAllocated === 0 ? "good" : "warning") : undefined}
          hint={allocation ? `of ${validated.toLocaleString()} validated farmers · ${percent(notAllocated, validated)}%` : undefined}
        />
      </Grid>

      <Grid item xs={12} md={6}>
        <ChartCard title="Vouchers by status" subtitle="Issued, collected, partly collected, stopped.">
          {breakdowns ? (
            <SegmentedBar ariaLabel="Vouchers by status" segments={segmentsFrom(breakdowns.voucher_status, VOUCHER_MEANING)} />
          ) : (
            <Skeleton variant="rounded" height={160} />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={6}>
        <ChartCard title="Allocation in the active season" subtitle="Validated farmers, by what they have been given.">
          {breakdowns ? (
            <SegmentedBar ariaLabel="Allocation" segments={segmentsFrom(breakdowns.allocation_status, ALLOCATION_MEANING)} />
          ) : (
            <Skeleton variant="rounded" height={140} />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={5}>
        <ChartCard title="Collected by gender" subtitle="People who have collected all or part of a voucher.">
          {breakdowns ? (
            <GenderSplit counts={breakdowns.redeemed_by_gender} ariaLabel="Collected by gender" />
          ) : (
            <Skeleton variant="rounded" height={180} />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={7}>
        <ChartCard title="Vouchers by package type" subtitle="All vouchers, issued and redeemed.">
          {breakdowns ? (
            <SegmentedBar
              ariaLabel="Vouchers by package type"
              segments={typeKeys.map((type, index) => ({
                key: type,
                label: PACKAGE_TYPE_LABELS[type as PackageType] ?? type,
                value: types[type] ?? 0,
                color: palette[index],
              }))}
            />
          ) : (
            <Skeleton variant="rounded" height={140} />
          )}
        </ChartCard>
      </Grid>
    </Grid>
  );
}
