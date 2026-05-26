import React, { useState } from "react";
import { Container, Paper, Typography, TextField, MenuItem, Button, Stack } from "@mui/material";
import { useAuth } from "../context/AuthContext.jsx";
import { useNavigate } from "react-router-dom";

export default function Login() {
  const { login } = useAuth();
  const navigate = useNavigate();

  const [username, setUsername] = useState("admin");
  const [role, setRole] = useState("admin");

  const onSubmit = async (e) => {
    e.preventDefault();
    await login({ username, role });
    navigate("/");
  };

  return (
    <Container maxWidth="sm" sx={{ mt: 8 }}>
      <Paper sx={{ p: 3 }}>
        <Typography variant="h5" sx={{ fontWeight: 800, mb: 2 }}>
          Login (Demo)
        </Typography>

        <form onSubmit={onSubmit}>
          <Stack spacing={2}>
            <TextField label="Username" value={username} onChange={(e) => setUsername(e.target.value)} />

            <TextField select label="Role" value={role} onChange={(e) => setRole(e.target.value)}>
              <MenuItem value="admin">Admin</MenuItem>
              <MenuItem value="officer">Registration Officer</MenuItem>
              <MenuItem value="dealer">Agro-dealer</MenuItem>
            </TextField>

            <Button type="submit" variant="contained" size="large">
              Continue
            </Button>

            <Typography variant="body2" color="text.secondary">
              Demo login: no password. Role controls which modules you can access.
            </Typography>
          </Stack>
        </form>
      </Paper>
    </Container>
  );
}
