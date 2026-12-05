import { useEffect, useState } from "react";
import { Link as RouterLink } from "react-router-dom";
import {
  Alert,
  Box,
  Card,
  CardContent,
  Grid,
  LinearProgress,
  Link,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Tooltip,
  Typography,
} from "@mui/material";
import {
  BarChart,
  LIST_MEANING,
  SegmentedBar,
  toneForShare,
  useStatusColors,
  type StatusTone,
} from "../../components/charts";
import StatCard from "../components/StatCard";
import ChartCard from "../components/ChartCard";
import { getVerificationSummary, type DistrictVerification, type VerificationSummary } from "../api";

const REFRESH_MS = 60_000;

/**
 * The verification exercise, district by district.
 *
 * Coverage is how much of PMU's list has been found. Quality is the state of
 * the people verified: matched to their line or not, fingers and photo on
 * file. A district can be high on one and low on the other, and both are
 * worth acting on, so they sit side by side. Refreshes every minute while
 * open, because the field keeps sending people.
 */
export default function VerificationDashboard() {
  const [data, setData] = useState<VerificationSummary | null>(null);
  const [error, setError] = useState<string | null>(null);
  const { fill } = useStatusColors();

  useEffect(() => {
    let alive = true;
    const load = () =>
      getVerificationSummary()
        .then((summary) => {
          if (!alive) return;
          setData(summary);
          setError(null);
        })
        .catch(() => alive && setError("Unable to load verification progress."));
    void load();
    const timer = window.setInterval(load, REFRESH_MS);
    return () => {
      alive = false;
      window.clearInterval(timer);
    };
  }, []);

  if (error && !data) return <Alert severity="error">{error}</Alert>;

  const t = data?.totals;
  const pct = (part: number, whole: number) => (whole === 0 ? 0 : Math.round((part / whole) * 100));

  const fingersPct = t ? pct(t.fingers_complete, t.verified) : 0;

  const top = (data?.districts ?? []).filter((d) => d.list_lines > 0 || d.verified > 0).slice(0, 12);

  return (
    <Grid container spacing={2}>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="PMU list found"
          value={t ? `${t.coverage}%` : null}
          tone={t ? toneForShare(t.coverage) : undefined}
          meter={t?.coverage}
          hint={t ? `${t.list_found.toLocaleString()} of ${t.list_lines.toLocaleString()} lines` : undefined}
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Verified in the field"
          value={t ? t.verified.toLocaleString() : null}
          hint={t ? `${t.today.toLocaleString()} today` : undefined}
          to="/farmers"
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label="Still to match"
          value={t ? t.to_check.toLocaleString() : null}
          tone={t ? (t.to_check === 0 ? "good" : "warning") : undefined}
          hint={
            t ? (
              <>
                <Link component={RouterLink} to="/farmers?f_on_list=to_check">
                  Open the list
                </Link>
                {` · ${t.not_on_list.toLocaleString()} not on the list`}
              </>
            ) : undefined
          }
        />
      </Grid>
      <Grid item xs={12} sm={6} lg={3}>
        <StatCard
          label={`All ${data?.fingers_required ?? 3} fingers`}
          value={t ? `${fingersPct}%` : null}
          tone={t ? toneForShare(fingersPct) : undefined}
          meter={t ? fingersPct : undefined}
          hint={
            t ? (
              <>
                <Link component={RouterLink} to="/farmers?f_fingers=none">
                  {t.fingers_none.toLocaleString()} with none
                </Link>
                {` · ${t.no_photo.toLocaleString()} without a photo`}
              </>
            ) : undefined
          }
        />
      </Grid>

      <Grid item xs={12} md={7}>
        <ChartCard title="PMU list found, by district" subtitle="Lines bound to a verified person, against the lines still open.">
          <BarChart
            stacked
            horizontal
            height={Math.max(240, top.length * 34)}
            categories={top.map((d) => d.district)}
            series={[
              { name: "Found", data: top.map((d) => d.list_found), color: fill.good },
              { name: "Not yet found", data: top.map((d) => Math.max(0, d.list_lines - d.list_found)), color: fill.neutral },
            ]}
          />
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={5}>
        <ChartCard title="Verified per day" subtitle="People verified in the field, last 14 days.">
          <BarChart
            height={240}
            categories={(data?.daily ?? []).map((d) =>
              new Date(`${d.date}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short" }),
            )}
            series={[{ name: "Verified", data: (data?.daily ?? []).map((d) => d.count) }]}
          />
        </ChartCard>
      </Grid>

      <Grid item xs={12} md={7}>
        <ChartCard title="Verified people against the PMU list" subtitle="Each person verified in the field, matched to a line or not.">
          {t ? (
            <SegmentedBar
              ariaLabel="Verified people against the PMU list"
              segments={Object.entries(LIST_MEANING).map(([key, meaning]) => ({
                key,
                label: meaning.label,
                tone: meaning.tone,
                value: t[key as "on_list" | "to_check" | "not_on_list"],
              }))}
            />
          ) : (
            <LinearProgress />
          )}
        </ChartCard>
      </Grid>
      <Grid item xs={12} md={5}>
        <ChartCard title="Biometrics on file" subtitle={`Verified people with all ${data?.fingers_required ?? 3} fingers, some, or none.`}>
          {t ? (
            <SegmentedBar
              ariaLabel="Biometrics on file"
              segments={[
                { key: "all", label: "All fingers", tone: "good", value: t.fingers_complete },
                { key: "some", label: "Some fingers", tone: "warning", value: Math.max(0, t.verified - t.fingers_complete - t.fingers_none) },
                { key: "none", label: "No fingers", tone: "critical", value: t.fingers_none },
              ]}
            />
          ) : (
            <LinearProgress />
          )}
        </ChartCard>
      </Grid>

      <Grid item xs={12}>
        <Card>
          <CardContent>
            <Typography sx={{ fontSize: 15, fontWeight: 700, lineHeight: 1.3, mb: 0.25 }}>
              District performance
            </Typography>
            <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 1.5 }}>
              Coverage of the PMU list, and the state of the people verified. Largest list first.
            </Typography>
            {data === null ? (
              <LinearProgress />
            ) : (
              <TableContainer>
                <Table size="small">
                  <TableHead>
                    <TableRow>
                      <TableCell>District</TableCell>
                      <TableCell sx={{ minWidth: 180 }}>PMU list found</TableCell>
                      <TableCell align="right">Verified</TableCell>
                      <TableCell align="right">Today</TableCell>
                      <TableCell align="right">On list</TableCell>
                      <TableCell align="right">To match</TableCell>
                      <TableCell align="right">Not on list</TableCell>
                      <TableCell sx={{ minWidth: 150 }}>All fingers</TableCell>
                      <TableCell align="right">No fingers</TableCell>
                      <TableCell align="right">No photo</TableCell>
                    </TableRow>
                  </TableHead>
                  <TableBody>
                    {data.districts.map((d) => (
                      <DistrictRow key={d.district_id ?? "none"} d={d} />
                    ))}
                  </TableBody>
                </Table>
              </TableContainer>
            )}
          </CardContent>
        </Card>
      </Grid>
    </Grid>
  );
}

function DistrictRow({ d }: { d: DistrictVerification }) {
  const fingersPct = d.verified === 0 ? 0 : Math.round((d.fingers_complete / d.verified) * 100);
  const { text } = useStatusColors();
  const flag = (n: number, tone: StatusTone) => (n > 0 ? { color: text[tone], fontWeight: 700 } : { color: "text.disabled" });

  return (
    <TableRow hover>
      <TableCell sx={{ fontWeight: 600 }}>{d.district}</TableCell>
      <TableCell>
        <Bar value={d.coverage} label={`${d.list_found.toLocaleString()} of ${d.list_lines.toLocaleString()}`} tone={toneForShare(d.coverage)} />
      </TableCell>
      <TableCell align="right">{d.verified.toLocaleString()}</TableCell>
      <TableCell align="right">{d.today.toLocaleString()}</TableCell>
      <TableCell align="right">{d.on_list.toLocaleString()}</TableCell>
      <TableCell align="right" sx={flag(d.to_check, "warning")}>
        {d.to_check.toLocaleString()}
      </TableCell>
      <TableCell align="right">{d.not_on_list.toLocaleString()}</TableCell>
      <TableCell>
        <Bar
          value={fingersPct}
          label={`${d.fingers_complete.toLocaleString()} of ${d.verified.toLocaleString()}`}
          tone={toneForShare(fingersPct)}
        />
      </TableCell>
      <TableCell align="right" sx={flag(d.fingers_none, "critical")}>
        {d.fingers_none.toLocaleString()}
      </TableCell>
      <TableCell align="right" sx={flag(d.no_photo, "warning")}>
        {d.no_photo.toLocaleString()}
      </TableCell>
    </TableRow>
  );
}

function Bar({ value, label, tone }: { value: number; label: string; tone: StatusTone }) {
  const { fill } = useStatusColors();
  return (
    <Tooltip title={label}>
      <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
        <Box sx={{ flex: 1, height: 6, borderRadius: 3, bgcolor: "action.hover", overflow: "hidden" }}>
          <Box sx={{ width: `${Math.min(100, value)}%`, height: "100%", borderRadius: 3, bgcolor: fill[tone] }} />
        </Box>
        <Typography sx={{ fontSize: 12, fontWeight: 700, minWidth: 36, textAlign: "right", fontVariantNumeric: "tabular-nums" }}>
          {value}%
        </Typography>
      </Box>
    </Tooltip>
  );
}
