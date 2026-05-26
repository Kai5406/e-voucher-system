import React, { useEffect, useState } from "react";
import { Paper, Typography, Grid, Card, CardContent } from "@mui/material";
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
    labels: ["Registered Farmers", "Vouchers Issued", "Vouchers Redeemed"],
    datasets: [
      {
        label: "Count",
        data: stats ? [stats.registeredFarmers, stats.vouchersIssued, stats.vouchersRedeemed] : [0, 0, 0]
      }
    ]
  };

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
    </Paper>
  );
}
