import React, { useState } from "react";
import { Paper, Typography, TextField, Button, Alert, Stack, Divider } from "@mui/material";
import { apiPost } from "../services/api.js";
import { useAuth } from "../context/AuthContext.jsx";

export default function AgroDealerPortal() {
  const { user } = useAuth();
  const [code, setCode] = useState("");
  const [result, setResult] = useState(null);
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);

  const validate = async () => {
    setError(null);
    setSuccess(null);
    setResult(null);
    try {
      const res = await apiPost("/dealer/validate", { code });
      setResult(res.data);
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Validation failed.");
    }
  };

  const redeem = async () => {
    setError(null);
    setSuccess(null);
    try {
      const res = await apiPost("/dealer/redeem", { code, dealerName: user?.username || "dealer" });
      setSuccess(`Redeemed successfully. Redemption ID: ${res.data.redemption.id}`);
      setResult(null);
      setCode("");
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Redemption failed.");
    }
  };

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Agro-dealer Portal
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Validate a voucher code then redeem it to record the transaction.
      </Typography>

      <Divider sx={{ mb: 2 }} />

      {success && <Alert severity="success" sx={{ mb: 2 }}>{success}</Alert>}
      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

      <Stack direction={{ xs: "column", md: "row" }} spacing={2} sx={{ mb: 2 }}>
        <TextField
          label="Voucher Code"
          value={code}
          onChange={(e) => setCode(e.target.value)}
          fullWidth
        />
        <Button variant="contained" onClick={validate} disabled={!code} sx={{ minWidth: 160 }}>
          Validate
        </Button>
      </Stack>

      {result && (
        <Paper variant="outlined" sx={{ p: 2 }}>
          <Typography sx={{ fontWeight: 700, mb: 1 }}>Validation Result</Typography>
          <Typography variant="body2">Farmer: {result.farmer?.fullName}</Typography>
          <Typography variant="body2">District: {result.farmer?.district}</Typography>
          <Typography variant="body2">Package: {result.voucher?.packageType}</Typography>
          <Typography variant="body2">Status: {result.voucher?.status}</Typography>

          <Button sx={{ mt: 2 }} variant="contained" onClick={redeem}>
            Redeem Now
          </Button>
        </Paper>
      )}
    </Paper>
  );
}
