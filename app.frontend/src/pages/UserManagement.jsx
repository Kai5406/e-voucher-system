import React, { useEffect, useMemo, useState } from "react";
import {
  Paper, Typography, Divider, Grid, TextField, MenuItem, Button, Alert,
  Table, TableHead, TableRow, TableCell, TableBody, Stack
} from "@mui/material";
import { useForm } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";
import { apiGet, apiPost } from "../services/api.js";

const schema = yup.object({
  username: yup.string().required("Username is required"),
  fullName: yup.string().required("Full name is required"),
  role: yup.string().oneOf(["admin", "officer", "dealer"]).required("Role is required")
});

export default function UserManagement() {
  const [users, setUsers] = useState([]);
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors, isSubmitting }
  } = useForm({ resolver: yupResolver(schema) });

  const load = async () => {
    const res = await apiGet("/users");
    setUsers(res.data);
  };

  useEffect(() => { load(); }, []);

  const onSubmit = async (data) => {
    setSuccess(null);
    setError(null);
    try {
      const res = await apiPost("/users", data);
      setSuccess(`Created user: ${res.data.username} (${res.data.role})`);
      reset();
      await load();
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Failed to create user.");
    }
  };

  const rows = useMemo(() => users || [], [users]);

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        User Management (Admin)
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Create users and assign roles for system access.
      </Typography>

      <Divider sx={{ mb: 2 }} />

      {success && <Alert severity="success" sx={{ mb: 2 }}>{success}</Alert>}
      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

      <form onSubmit={handleSubmit(onSubmit)}>
        <Grid container spacing={2} sx={{ mb: 2 }}>
          <Grid item xs={12} md={4}>
            <TextField
              label="Username"
              fullWidth
              {...register("username")}
              error={!!errors.username}
              helperText={errors.username?.message}
            />
          </Grid>
          <Grid item xs={12} md={4}>
            <TextField
              label="Full Name"
              fullWidth
              {...register("fullName")}
              error={!!errors.fullName}
              helperText={errors.fullName?.message}
            />
          </Grid>
          <Grid item xs={12} md={4}>
            <TextField
              select
              label="Role"
              fullWidth
              defaultValue="officer"
              {...register("role")}
              error={!!errors.role}
              helperText={errors.role?.message}
            >
              <MenuItem value="admin">Admin</MenuItem>
              <MenuItem value="officer">Registration Officer</MenuItem>
              <MenuItem value="dealer">Agro-dealer</MenuItem>
            </TextField>
          </Grid>
        </Grid>

        <Stack direction="row" spacing={2}>
          <Button type="submit" variant="contained" disabled={isSubmitting}>
            {isSubmitting ? "Saving..." : "Create User"}
          </Button>
          <Button type="button" variant="outlined" onClick={() => reset()}>
            Clear
          </Button>
        </Stack>
      </form>

      <Divider sx={{ my: 2 }} />

      <Typography variant="subtitle1" sx={{ fontWeight: 700, mb: 1 }}>
        Existing Users
      </Typography>

      <Table size="small">
        <TableHead>
          <TableRow>
            <TableCell>Username</TableCell>
            <TableCell>Full Name</TableCell>
            <TableCell>Role</TableCell>
            <TableCell>Active</TableCell>
            <TableCell>Created</TableCell>
          </TableRow>
        </TableHead>
        <TableBody>
          {rows.map((u) => (
            <TableRow key={u.id}>
              <TableCell>{u.username}</TableCell>
              <TableCell>{u.fullName}</TableCell>
              <TableCell>{u.role}</TableCell>
              <TableCell>{u.active ? "Yes" : "No"}</TableCell>
              <TableCell>{u.createdAt ? new Date(u.createdAt).toLocaleString() : "-"}</TableCell>
            </TableRow>
          ))}
          {rows.length === 0 && (
            <TableRow>
              <TableCell colSpan={5} align="center">
                No users yet.
              </TableCell>
            </TableRow>
          )}
        </TableBody>
      </Table>
    </Paper>
  );
}
