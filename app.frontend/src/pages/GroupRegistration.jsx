import React, { useEffect, useState } from "react";
import { Paper, Typography, Grid, TextField, Button, Stack, Alert, Divider } from "@mui/material";
import { useForm } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";
import { apiGet, apiPost } from "../services/api.js";

const schema = yup.object({
  name: yup.string().required("Group name is required"),
  district: yup.string().required("District is required"),
  epa: yup.string().required("EPA is required"),
  section: yup.string().required("Section is required"),
  leaderName: yup.string().required("Leader name is required"),
  leaderPhone: yup.string().required("Leader phone is required")
});

export default function GroupRegistration() {
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);
  const [groups, setGroups] = useState([]);

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors, isSubmitting }
  } = useForm({ resolver: yupResolver(schema) });

  const load = async () => {
    const res = await apiGet("/groups");
    setGroups(res.data);
  };

  useEffect(() => { load(); }, []);

  const onSubmit = async (data) => {
    setSuccess(null);
    setError(null);
    try {
      const res = await apiPost("/groups", data);
      setSuccess(`Registered group: ${res.data.name} (ID: ${res.data.id})`);
      reset();
      await load();
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Failed to register group.");
    }
  };

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Group Registration
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Register farmer groups (clubs/cooperatives) with location and leader details.
      </Typography>

      <Divider sx={{ mb: 2 }} />

      {success && <Alert severity="success" sx={{ mb: 2 }}>{success}</Alert>}
      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

      <form onSubmit={handleSubmit(onSubmit)}>
        <Grid container spacing={2}>
          <Grid item xs={12} md={6}>
            <TextField
              label="Group Name"
              fullWidth
              {...register("name")}
              error={!!errors.name}
              helperText={errors.name?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="District"
              fullWidth
              {...register("district")}
              error={!!errors.district}
              helperText={errors.district?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="EPA"
              fullWidth
              {...register("epa")}
              error={!!errors.epa}
              helperText={errors.epa?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Section"
              fullWidth
              {...register("section")}
              error={!!errors.section}
              helperText={errors.section?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Group Leader Name"
              fullWidth
              {...register("leaderName")}
              error={!!errors.leaderName}
              helperText={errors.leaderName?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Leader Phone"
              fullWidth
              {...register("leaderPhone")}
              error={!!errors.leaderPhone}
              helperText={errors.leaderPhone?.message}
            />
          </Grid>
        </Grid>

        <Stack direction="row" spacing={2} sx={{ mt: 2 }}>
          <Button type="submit" variant="contained" disabled={isSubmitting}>
            {isSubmitting ? "Saving..." : "Register Group"}
          </Button>
          <Button type="button" variant="outlined" onClick={() => reset()}>
            Clear
          </Button>
        </Stack>
      </form>

      <Divider sx={{ my: 2 }} />
      <Typography variant="subtitle1" sx={{ fontWeight: 700, mb: 1 }}>
        Existing Groups
      </Typography>

      <Grid container spacing={2}>
        {groups.map((g) => (
          <Grid key={g.id} item xs={12} md={6}>
            <Paper variant="outlined" sx={{ p: 2 }}>
              <Typography sx={{ fontWeight: 700 }}>{g.name}</Typography>
              <Typography variant="body2" color="text.secondary">
                {g.district} • {g.epa} • {g.section}
              </Typography>
              <Typography variant="body2">Leader: {g.leaderName} ({g.leaderPhone})</Typography>
              <Typography variant="caption" color="text.secondary">ID: {g.id}</Typography>
            </Paper>
          </Grid>
        ))}
        {groups.length === 0 && (
          <Grid item xs={12}>
            <Typography variant="body2" color="text.secondary">
              No groups yet.
            </Typography>
          </Grid>
        )}
      </Grid>
    </Paper>
  );
}
