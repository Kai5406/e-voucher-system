import React, { useEffect, useState } from "react";
import {
  Paper,
  Typography,
  Grid,
  TextField,
  Button,
  MenuItem,
  Alert,
  Table,
  TableHead,
  TableRow,
  TableCell,
  TableBody,
  Stack,
  Divider,
  Chip,
} from "@mui/material";
import { apiGet, apiPost } from "../services/api.js";

const DEFAULT_PACKAGES = {
  SEEDS: [{ inputName: "Seed", quantityKg: 2 }],
  FERTILIZER: [{ inputName: "Fertilizer", quantityKg: 50 }],
  "FERTILIZER+SEEDS": [
    { inputName: "Fertilizer", quantityKg: 50 },
    { inputName: "Seed", quantityKg: 2 },
  ],
};

function toPackageTypes(key) {
  if (key === "FERTILIZER+SEEDS") return ["FERTILIZER", "SEEDS"];
  return [key];
}

export default function VoucherAllocation() {
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);

  // Group search
  const [district, setDistrict] = useState("");
  const [epa, setEpa] = useState("");
  const [groupQ, setGroupQ] = useState("");
  const [groups, setGroups] = useState([]);
  const [selectedGroupId, setSelectedGroupId] = useState("");

  // Farmers in group
  const [farmers, setFarmers] = useState([]);
  const [farmerId, setFarmerId] = useState("");

  // Package
  const [packageKey, setPackageKey] = useState("FERTILIZER");
  const [items, setItems] = useState(DEFAULT_PACKAGES.FERTILIZER);

  // Vouchers list
  const [vouchers, setVouchers] = useState([]);

  // Voucher generation module
  const [generated, setGenerated] = useState(null);

  const loadGroups = async () => {
    const res = await apiGet("/groups", {
      district: district || undefined,
      epa: epa || undefined,
      q: groupQ || undefined,
    });
    setGroups(res.data);
    if (selectedGroupId && !res.data.find((g) => g.id === selectedGroupId)) {
      setSelectedGroupId("");
    }
  };

  const loadFarmers = async (gid) => {
    if (!gid) {
      setFarmers([]);
      setFarmerId("");
      return;
    }
    const res = await apiGet("/farmers", { groupId: gid });
    setFarmers(res.data);
    if (farmerId && !res.data.find((f) => f.id === farmerId)) setFarmerId("");
  };

  const loadVouchers = async () => {
    const r = await apiGet("/reports/summary");
    setVouchers(r.data.vouchers || []);
  };

  useEffect(() => {
    loadGroups();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    loadFarmers(selectedGroupId);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedGroupId]);

  useEffect(() => {
    setItems(DEFAULT_PACKAGES[packageKey] || []);
  }, [packageKey]);

  useEffect(() => {
    loadVouchers();
  }, []);

  const statusChip = (status) => {
    if (status === "FULL") return <Chip size="small" color="success" label="Full Allocation" />;
    if (status === "PARTIAL") return <Chip size="small" color="warning" label="Partial Allocation" />;
    return <Chip size="small" label="No Allocation" />;
  };

  const updateItem = (idx, key, value) => {
    setItems((prev) => prev.map((it, i) => (i === idx ? { ...it, [key]: value } : it)));
  };

  const generateVoucher = async () => {
    setSuccess(null);
    setError(null);
    try {
      const res = await apiPost("/vouchers/generate", { packageType: packageKey, items });
      setGenerated(res.data);
      setSuccess(`Voucher generated: ${res.data.code}. Now assign it to a farmer in a group.`);
      await loadVouchers();
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Failed to generate voucher.");
    }
  };

  const assignGenerated = async () => {
    setSuccess(null);
    setError(null);
    if (!generated) return setError("Generate a voucher first.");
    if (!selectedGroupId) return setError("Select a group first.");
    if (!farmerId) return setError("Select a farmer first.");

    try {
      const res = await apiPost("/vouchers/assign", {
        voucherId: generated.id,
        farmerId,
        groupId: selectedGroupId,
      });
      setSuccess(`Voucher assigned and issued: ${res.data.code}`);
      setGenerated(null);
      await loadFarmers(selectedGroupId);
      await loadVouchers();
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Failed to assign voucher.");
    }
  };

  const allocateDirect = async () => {
    setSuccess(null);
    setError(null);
    if (!farmerId) return setError("Select a farmer first.");

    try {
      // If combined package, issue two vouchers so status can be PARTIAL/FULL properly
      const types = toPackageTypes(packageKey);
      for (const t of types) {
        const its = DEFAULT_PACKAGES[t] || [];
        await apiPost("/vouchers/allocate", { farmerId, packageType: t, items: its });
      }
      setSuccess("Voucher allocation completed.");
      await loadFarmers(selectedGroupId);
      await loadVouchers();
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
        Search groups (District/EPA/Name/ID), select farmer, generate/assign vouchers, and track Partial/Full allocation.
      </Typography>

      <Divider sx={{ mb: 2 }} />

      {success && <Alert severity="success" sx={{ mb: 2 }}>{success}</Alert>}
      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

      <Typography variant="subtitle1" sx={{ fontWeight: 800, mb: 1 }}>
        A) Search & Select Group
      </Typography>

      <Grid container spacing={2} sx={{ mb: 2 }}>
        <Grid item xs={12} md={3}>
          <TextField label="District" value={district} onChange={(e) => setDistrict(e.target.value)} fullWidth />
        </Grid>
        <Grid item xs={12} md={3}>
          <TextField label="EPA" value={epa} onChange={(e) => setEpa(e.target.value)} fullWidth />
        </Grid>
        <Grid item xs={12} md={4}>
          <TextField
            label="Group Name or Group ID"
            value={groupQ}
            onChange={(e) => setGroupQ(e.target.value)}
            fullWidth
          />
        </Grid>
        <Grid item xs={12} md={2}>
          <Button fullWidth variant="outlined" sx={{ height: "56px" }} onClick={loadGroups}>
            Search
          </Button>
        </Grid>

        <Grid item xs={12}>
          <TextField
            select
            fullWidth
            label="Select Group"
            value={selectedGroupId}
            onChange={(e) => setSelectedGroupId(e.target.value)}
          >
            <MenuItem value="">(select)</MenuItem>
            {groups.map((g) => (
              <MenuItem key={g.id} value={g.id}>
                {g.name} ({g.id}) — {g.district} / {g.epa}
              </MenuItem>
            ))}
          </TextField>
        </Grid>
      </Grid>

      <Divider sx={{ my: 2 }} />

      <Typography variant="subtitle1" sx={{ fontWeight: 800, mb: 1 }}>
        B) Select Farmer (Allocation Status)
      </Typography>

      <Grid container spacing={2} sx={{ mb: 2 }}>
        <Grid item xs={12}>
          <TextField
            select
            fullWidth
            label="Farmer"
            value={farmerId}
            onChange={(e) => setFarmerId(e.target.value)}
            disabled={!selectedGroupId}
          >
            <MenuItem value="">(select)</MenuItem>
            {farmers.map((f) => (
              <MenuItem key={f.id} value={f.id}>
                {f.fullName} (Farmer ID: {f.id})
              </MenuItem>
            ))}
          </TextField>
        </Grid>
      </Grid>

      {farmers.length > 0 && (
        <Table size="small" sx={{ mb: 2 }}>
          <TableHead>
            <TableRow>
              <TableCell>Farmer</TableCell>
              <TableCell>National ID</TableCell>
              <TableCell>Phone</TableCell>
              <TableCell>Allocation Status</TableCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {farmers.map((f) => (
              <TableRow key={f.id} selected={f.id === farmerId}>
                <TableCell>{f.fullName}</TableCell>
                <TableCell>{f.nationalId}</TableCell>
                <TableCell>{f.phone}</TableCell>
                <TableCell>{statusChip(f.allocationStatus)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}

      <Divider sx={{ my: 2 }} />

      <Typography variant="subtitle1" sx={{ fontWeight: 800, mb: 1 }}>
        C) Voucher Generation Module
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
        Generate voucher code first, then assign to a selected farmer in a selected group (search works up to EPA).
      </Typography>

      <Grid container spacing={2} sx={{ mb: 1 }}>
        <Grid item xs={12} md={4}>
          <TextField
            select
            fullWidth
            label="Package Type"
            value={packageKey}
            onChange={(e) => setPackageKey(e.target.value)}
          >
            <MenuItem value="FERTILIZER">Fertilizer</MenuItem>
            <MenuItem value="SEEDS">Seed</MenuItem>
            <MenuItem value="FERTILIZER+SEEDS">Fertilizer + Seed</MenuItem>
          </TextField>
        </Grid>

        <Grid item xs={12} md={8}>
          <Paper variant="outlined" sx={{ p: 2 }}>
            <Typography sx={{ fontWeight: 700, mb: 1 }}>
              Package Type Details (Inputs)
            </Typography>

            {items.map((it, idx) => (
              <Grid container spacing={2} key={idx} sx={{ mb: 1 }}>
                <Grid item xs={12} md={6}>
                  <TextField
                    label="Input Name"
                    fullWidth
                    value={it.inputName}
                    onChange={(e) => updateItem(idx, "inputName", e.target.value)}
                  />
                </Grid>
                <Grid item xs={12} md={6}>
                  <TextField
                    label="Quantity (kg)"
                    type="number"
                    fullWidth
                    value={it.quantityKg}
                    onChange={(e) => updateItem(idx, "quantityKg", Number(e.target.value))}
                  />
                </Grid>
              </Grid>
            ))}

            {items.length === 0 && (
              <Typography variant="body2" color="text.secondary">
                No items.
              </Typography>
            )}
          </Paper>
        </Grid>

        <Grid item xs={12} md={4}>
          <Button fullWidth variant="contained" sx={{ height: "56px" }} onClick={generateVoucher}>
            Generate Voucher
          </Button>
        </Grid>

        <Grid item xs={12} md={8}>
          <Paper variant="outlined" sx={{ p: 2, height: "100%" }}>
            <Typography sx={{ fontWeight: 700 }}>Generated Voucher</Typography>
            {generated ? (
              <>
                <Typography variant="body2">
                  Code: <b>{generated.code}</b>
                </Typography>
                <Typography variant="body2">Status: {generated.status}</Typography>
                <Typography variant="body2">Package: {generated.packageType}</Typography>
              </>
            ) : (
              <Typography variant="body2" color="text.secondary">
                No generated voucher yet.
              </Typography>
            )}
          </Paper>
        </Grid>

        <Grid item xs={12}>
          <Button
            variant="outlined"
            onClick={assignGenerated}
            disabled={!generated || !selectedGroupId || !farmerId}
          >
            Assign Generated Voucher to Selected Farmer
          </Button>
        </Grid>
      </Grid>

      <Divider sx={{ my: 2 }} />

      <Typography variant="subtitle1" sx={{ fontWeight: 800, mb: 1 }}>
        D) Direct Allocation (Quick Issue)
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
        Issues voucher(s) directly to selected farmer. Combined package issues separate Seed & Fertilizer vouchers.
      </Typography>

      <Stack direction={{ xs: "column", md: "row" }} spacing={2} sx={{ mb: 2 }}>
        <TextField
          select
          label="Package Type"
          value={packageKey}
          onChange={(e) => setPackageKey(e.target.value)}
          sx={{ minWidth: 280 }}
        >
          <MenuItem value="FERTILIZER">Fertilizer</MenuItem>
          <MenuItem value="SEEDS">Seed</MenuItem>
          <MenuItem value="FERTILIZER+SEEDS">Fertilizer + Seed</MenuItem>
        </TextField>

        <Button variant="contained" disabled={!farmerId} onClick={allocateDirect}>
          Allocate to Farmer
        </Button>
      </Stack>

      <Divider sx={{ my: 2 }} />

      <Typography variant="subtitle1" sx={{ fontWeight: 800, mb: 1 }}>
        Issued / Generated Vouchers
      </Typography>

      <Table size="small">
        <TableHead>
          <TableRow>
            <TableCell>Code</TableCell>
            <TableCell>Group</TableCell>
            <TableCell>Farmer</TableCell>
            <TableCell>Package</TableCell>
            <TableCell>Status</TableCell>
          </TableRow>
        </TableHead>
        <TableBody>
          {vouchers.map((v) => (
            <TableRow key={v.id}>
              <TableCell>{v.code}</TableCell>
              <TableCell>{v.groupId || "-"}</TableCell>
              <TableCell>{v.farmerId || "-"}</TableCell>
              <TableCell>{v.packageType}</TableCell>
              <TableCell>{v.status}</TableCell>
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
    </Paper>
  );
}