import React, { useEffect, useMemo, useState } from "react";
import {
  Paper, Typography, Divider, Grid, Card, CardContent,
  Table, TableHead, TableRow, TableCell, TableBody, Button
} from "@mui/material";
import { apiGet } from "../services/api.js";

function downloadCSV(filename, rows) {
  const header = Object.keys(rows[0] || {}).join(",");
  const lines = rows.map((r) =>
    Object.values(r)
      .map((v) => `"${String(v ?? "").replaceAll('"', '""')}"`)
      .join(",")
  );
  const csv = [header, ...lines].join("\n");
  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = filename;
  link.click();
  URL.revokeObjectURL(link.href);
}

export default function Reports() {
  const [summary, setSummary] = useState(null);

  useEffect(() => {
    (async () => {
      const res = await apiGet("/reports/summary");
      setSummary(res.data);
    })();
  }, []);

  const districtRows = useMemo(() => {
    const by = summary?.byDistrict || {};
    return Object.keys(by).map((k) => ({ district: k, farmers: by[k] }));
  }, [summary]);

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Reporting Dashboard
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Quick summary reports and export.
      </Typography>

      <Divider sx={{ mb: 2 }} />

      <Grid container spacing={2}>
        <Grid item xs={12} md={4}>
          <Card>
            <CardContent>
              <Typography sx={{ fontWeight: 700 }}>Farmers by District</Typography>
              <Typography variant="body2" color="text.secondary">
                Summary of registered farmers grouped by district.
              </Typography>

              <Button
                sx={{ mt: 2 }}
                variant="outlined"
                disabled={districtRows.length === 0}
                onClick={() => downloadCSV("farmers_by_district.csv", districtRows)}
              >
                Export CSV
              </Button>
            </CardContent>
          </Card>
        </Grid>

        <Grid item xs={12} md={8}>
          <Table size="small">
            <TableHead>
              <TableRow>
                <TableCell>District</TableCell>
                <TableCell>Farmers</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {districtRows.map((r) => (
                <TableRow key={r.district}>
                  <TableCell>{r.district}</TableCell>
                  <TableCell>{r.farmers}</TableCell>
                </TableRow>
              ))}
              {districtRows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={2} align="center">
                    No data yet. Register farmers first.
                  </TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </Grid>

        <Grid item xs={12}>
          <Card>
            <CardContent>
              <Typography sx={{ fontWeight: 700, mb: 1 }}>Issued Vouchers</Typography>

              <Button
                variant="outlined"
                sx={{ mb: 1 }}
                disabled={(summary?.vouchers || []).length === 0}
                onClick={() => downloadCSV("vouchers.csv", summary.vouchers)}
              >
                Export Vouchers CSV
              </Button>

              <Table size="small">
                <TableHead>
                  <TableRow>
                    <TableCell>Code</TableCell>
                    <TableCell>Farmer ID</TableCell>
                    <TableCell>Package</TableCell>
                    <TableCell>Status</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {(summary?.vouchers || []).map((v) => (
                    <TableRow key={v.id}>
                      <TableCell>{v.code}</TableCell>
                      <TableCell>{v.farmerId}</TableCell>
                      <TableCell>{v.packageType}</TableCell>
                      <TableCell>{v.status}</TableCell>
                    </TableRow>
                  ))}
                  {(summary?.vouchers || []).length === 0 && (
                    <TableRow>
                      <TableCell colSpan={4} align="center">
                        No vouchers yet.
                      </TableCell>
                    </TableRow>
                  )}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        </Grid>
      </Grid>
    </Paper>
  );
}
