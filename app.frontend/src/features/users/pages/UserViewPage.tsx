import type { ReactNode } from "react";
import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import {
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Divider,
  Stack,
  Typography,
} from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { getUser } from "../api";
import type { UserRecord } from "../types";

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <Box>
      <Typography
        sx={{
          fontSize: 12,
          textTransform: "uppercase",
          letterSpacing: 0.6,
          color: "text.secondary",
          fontWeight: 700,
        }}
      >
        {label}
      </Typography>
      <Box sx={{ mt: 0.5 }}>{children}</Box>
    </Box>
  );
}

export default function UserViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("users.update");
  const [user, setUser] = useState<UserRecord | null>(null);

  useEffect(() => {
    void getUser(id).then(setUser);
  }, [id]);

  if (!user) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  return (
    <>
      <PageHeader
        title={user.name}
        crumbs={[{ label: "Users", to: "/users" }, { label: user.name }]}
        actions={
          canWrite ? (
            <Button variant="contained" startIcon={<EditIcon />} onClick={() => navigate(`/users/${id}/edit`)}>
              Edit
            </Button>
          ) : null
        }
      />
      <Card sx={{ maxWidth: 640 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={2.5}>
            <Field label="Full name">
              <Typography>{user.name}</Typography>
            </Field>
            <Divider />
            <Field label="Email">
              <Typography>{user.email}</Typography>
            </Field>
            <Divider />
            <Field label="Roles">
              {(user.roles ?? []).length > 0 ? (
                <Stack direction="row" spacing={0.5} sx={{ flexWrap: "wrap", gap: 0.5 }}>
                  {user.roles.map((role) => (
                    <Chip
                      key={role}
                      size="small"
                      label={role}
                      sx={{ textTransform: "capitalize" }}
                    />
                  ))}
                </Stack>
              ) : (
                <Typography color="text.secondary">—</Typography>
              )}
            </Field>
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}
