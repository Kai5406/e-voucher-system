import { useEffect, useMemo, useState } from "react";
import { Box, Card, CardContent, Grid, Typography } from "@mui/material";
import { Bar } from "react-chartjs-2";
import {
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LinearScale,
  Tooltip,
} from "chart.js";
import { apiGet } from "../services/api.js";

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

interface Stats {
  registeredFarmers: number;
  totalGroups: number;
  vouchersIssued: number;
  vouchersRedeemed: number;
  redemptionRate: number;
}

const statCards = [
  { key: "registeredFarmers", label: "Registered Farmers" },
  { key: "totalGroups", label: "Groups Registered" },
  { key: "vouchersIssued", label: "Vouchers Issued" },
  { key: "vouchersRedeemed", label: "Vouchers Redeemed" },
] as const satisfies ReadonlyArray<{ key: keyof Stats; label: string }>;

export default function Dashboard() {
  const [stats, setStats] = useState<Stats | null>(null);

  useEffect(() => {
    void (async () => {
      const res = await apiGet("/stats");
      setStats(res.data as Stats);
    })();
  }, []);

  const chartData = useMemo(
    () => ({
      labels: ["Farmers", "Groups", "Issued", "Redeemed"],
      datasets: [
        {
          label: "Count",
          backgroundColor: "#2e7d32",
          borderRadius: 6,
          data: stats
            ? [stats.registeredFarmers, stats.totalGroups, stats.vouchersIssued, stats.vouchersRedeemed]
            : [0, 0, 0, 0],
        },
      ],
    }),
    [stats],
  );

  return (
    <Box>
      <Typography variant="h5" sx={{ mb: 0.5 }}>
        Dashboard
      </Typography>
      <Typography color="text.secondary" sx={{ mb: 3 }}>
        Programme overview at a glance.
      </Typography>

      <Grid container spacing={2}>
        {statCards.map((card) => (
          <Grid item xs={12} sm={6} md={3} key={card.key}>
            <Card sx={{ height: "100%" }}>
              <CardContent>
                <Typography
                  sx={{
                    fontSize: 12,
                    letterSpacing: 0.6,
                    textTransform: "uppercase",
                    color: "text.secondary",
                    fontWeight: 700,
                  }}
                >
                  {card.label}
                </Typography>
                <Typography variant="h3" sx={{ mt: 1 }}>
                  {stats ? stats[card.key] : "—"}
                </Typography>
              </CardContent>
            </Card>
          </Grid>
        ))}

        <Grid item xs={12} md={3}>
          <Card sx={{ height: "100%", border: "none", bgcolor: "primary.main", color: "#fff" }}>
            <CardContent>
              <Typography
                sx={{ fontSize: 12, letterSpacing: 0.6, textTransform: "uppercase", opacity: 0.85, fontWeight: 700 }}
              >
                Redemption Rate
              </Typography>
              <Typography variant="h3" sx={{ mt: 1 }}>
                {stats ? `${stats.redemptionRate}%` : "—"}
              </Typography>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={9}>
          <Card sx={{ height: "100%" }}>
            <CardContent>
              <Typography variant="h6" sx={{ mb: 2 }}>
                Overview
              </Typography>
              <Box sx={{ height: 300 }}>
                <Bar
                  data={chartData}
                  options={{ maintainAspectRatio: false, plugins: { legend: { display: false } } }}
                />
              </Box>
            </CardContent>
          </Card>
        </Grid>
      </Grid>
    </Box>
  );
}
