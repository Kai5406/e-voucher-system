import React, { useEffect, useState } from "react";
import {
  Paper, Typography, Grid, TextField, Button, MenuItem, Alert,
  Table, TableHead, TableRow, TableCell, TableBody, Stack, Divider
} from "@mui/material";
import { apiGet, apiPost } from "../services/api.js";

export default function VoucherAllocation() {
  const [farmers, setFarmers] = useState([]);
  const [farmerId, setFarmerId] = useState("");
  const [packageType, setPackageType] = useState("FERTILIZER");
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);
  const [vouchers, setVouchers] = useState([]);

  const load = async () => {
    const f = await apiGet("/farmers");
    setFarmers(f.data);
    const r = await apiGet("/reports/summary");
    setVouchers(r.data.vouchers || []);
  };

  useEffect(() => { load(); }, []);

  const allocate = async () => {
    setSuccess(null);
    setError(null);
    try {
      const res = await apiPost("/vouchers/allocate", { farmerId, packageType });
      setSuccess(`Voucher allocated. Code: ${res.data.code}`);
      await load();
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Allocation failed.");
    }
  };

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Voucher Allocation (Admin)
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Select a farmer and issue a voucher package (e.g., fertilizer, seeds).
      </Typography>

      <Divider sx={{ mb: 2 }} />

      {success && <Alert severity="success" sx={{ mb: 2 }}>{success}</Alert>}
      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

      <Grid container spacing={2} sx={{ mb: 2 }}>
        <Grid item xs={12} md={6}>
          <TextField
            select
            fullWidth
            label="Farmer"
            value={farmerId}
            onChange={(e) => setFarmerId(e.target.value)}
          >
            {farmers.map((f) => (
              <MenuItem key={f.id} value={f.id}>
                {f.fullName} — {f.district} (ID: {f.id})
              </MenuItem>
            ))}
          </TextField>
        </Grid>

        <Grid item xs={12} md={4}>
          <TextField
            select
            fullWidth
            label="Package Type"
            value={packageType}
            onChange={(e) => setPackageType(e.target.value)}
          >
            <MenuItem value="FERTILIZER">Fertilizer</MenuItem>
            <MenuItem value="SEEDS">Seeds</MenuItem>
            <MenuItem value="FERTILIZER+SEEDS">Fertilizer + Seeds</MenuItem>
          </TextField>
        </Grid>

        <Grid item xs={12} md={2}>
          <Button
            fullWidth
            variant="contained"
            sx={{ height: "56px" }}
            disabled={!farmerId}
            onClick={allocate}
          >
            Allocate
          </Button>
        </Grid>
      </Grid>

      <Stack spacing={1}>
        <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>
          Issued Vouchers
        </Typography>

        <Table size="small">
          <TableHead>
            <TableRow>
              <TableCell>Code</TableCell>
              <TableCell>Farmer ID</TableCell>
              <TableCell>Package</TableCell>
              <TableCell>Status</TableCell>
              <TableCell>Issued At</TableCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {vouchers.map((v) => (
              <TableRow key={v.id}>
                <TableCell>{v.code}</TableCell>
                <TableCell>{v.farmerId}</TableCell>
                <TableCell>{v.packageType}</TableCell>
                <TableCell>{v.status}</TableCell>
                <TableCell>{new Date(v.issuedAt).toLocaleString()}</TableCell>
              </TableRow>
            ))}
            {vouchers.length === 0 && (
              <TableRow>
                <TableCell colSpan={5} align="center">
                  No vouchers yet. Register farmers, then allocate.
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </Stack>
    </Paper>
  );
}
