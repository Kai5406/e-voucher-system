import React, { useEffect, useState, useMemo } from "react";
import { Paper, Typography, Grid, Card, CardContent,Divider } from "@mui/material";
import { apiGet } from "../services/api.js";
import { Bar } from "react-chartjs-2";
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  BarElement,
  Tooltip,
  Legend
} from "chart.js";

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

export default function Dashboard() {
  const [stats, setStats] = useState(null);

  useEffect(() => {
    (async () => {
      const res = await apiGet("/stats");
      setStats(res.data);
    })();
  }, []);

  const chartData = {
    labels: ["Registered Farmers","Registered Groups", "Vouchers Issued", "Vouchers Redeemed"],
    datasets: [
      {
        label: "Count",
        data: stats ? [stats.registeredFarmers,stats.registeredGroups,stats.vouchersIssued, stats.vouchersRedeemed] : [0, 0, 0,0]
      }
    ]
  };

  const groupsByDistrict = stats?.groupsByDistrict || {};
  const districtLabels = Object.keys(groupsByDistrict);
  const districtData = {
    labels: districtLabels,
    datasets: [{ label: "Groups", data: districtLabels.map((d) => groupsByDistrict[d]) }],
  };

  const epaRows = useMemo(() => {
    const d = stats?.groupsByDistrictEpa || {};
    const rows = [];
    Object.keys(d).forEach((district) => {
      Object.keys(d[district] || {}).forEach((epa) => {
        rows.push({ district, epa, groups: d[district][epa] });
      });
    });
    return rows;
  }, [stats]);

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800, mb: 2 }}>
        Admin / Officer Dashboard
      </Typography>

      <Grid container spacing={2}>
        <Grid item xs={12} md={3}>
          <Card>
            <CardContent>
              <Typography variant="body2" color="text.secondary">Registered Farmers</Typography>
              <Typography variant="h4" sx={{ fontWeight: 800 }}>
                {stats?.registeredFarmers ?? "-"}
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={3}>
          <Card>
            <CardContent>
              <Typography variant="body2" color="text.secondary">
                Groups Registered
              </Typography>
              <Typography variant="h4" sx={{ fontWeight: 800 }}>
                {stats?.registeredGroups ?? "-"}
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={3}>
          <Card>
            <CardContent>
              <Typography variant="body2" color="text.secondary">Vouchers Issued</Typography>
              <Typography variant="h4" sx={{ fontWeight: 800 }}>
                {stats?.vouchersIssued ?? "-"}
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={3}>
          <Card>
            <CardContent>
              <Typography variant="body2" color="text.secondary">Vouchers Redeemed</Typography>
              <Typography variant="h4" sx={{ fontWeight: 800 }}>
                {stats?.vouchersRedeemed ?? "-"}
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={3}>
          <Card>
            <CardContent>
              <Typography variant="body2" color="text.secondary">Redemption Rate</Typography>
              <Typography variant="h4" sx={{ fontWeight: 800 }}>
                {stats ? `${stats.redemptionRate}%` : "-"}
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12}>
          <Card>
            <CardContent>
              <Typography variant="subtitle1" sx={{ fontWeight: 700, mb: 1 }}>
                Overview
              </Typography>
              <Bar data={chartData} />
            </CardContent>
          </Card>
        </Grid>
      </Grid>

      <Grid item xs={12} md={6}>
          <Card>
            <CardContent>
              <Typography variant="subtitle1" sx={{ fontWeight: 700, mb: 1 }}>
                Group Statistics by District
              </Typography>
              {districtLabels.length > 0 ? (
                <Bar data={districtData} />
              ) : (
                <Typography variant="body2" color="text.secondary">
                  No groups yet.
                </Typography>
              )}
            </CardContent>
          </Card>
      </Grid>
       <Grid item xs={12} md={6}>
          <Card>
            <CardContent>
              <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>
                Breakdown by EPA
              </Typography>
              <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                (District → EPA group counts)
              </Typography>
              <Divider sx={{ mb: 1 }} />
              {epaRows.length === 0 ? (
                <Typography variant="body2" color="text.secondary">
                  No EPA data yet.
                </Typography>
              ) : (
                <div style={{ maxHeight: 320, overflow: "auto" }}>
                  {epaRows.map((r, idx) => (
                    <Typography key={idx} variant="body2">
                      {r.district} — {r.epa}: <b>{r.groups}</b>
                    </Typography>
                  ))}
                </div>
              )}
            </CardContent>
          </Card>
        </Grid>
    </Paper>
  );
}
