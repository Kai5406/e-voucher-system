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
import PhonelinkEraseIcon from "@mui/icons-material/esm/PhonelinkErase";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { getUser, releaseUserDevice } from "../api";
import type { UserRecord, UserType } from "../types";

const USER_TYPE_LABEL: Record<UserType, string> = {
  INTERNAL: "Internal staff",
  DEALER: "Agro-dealer",
  FARMER: "Farmer",
  EXTERNAL: "External partner",
};

const USER_TYPE_TONE: Record<UserType, { bg: string; fg: string }> = {
  INTERNAL: { bg: "rgba(0,110,182,0.12)", fg: "primary.main" },
  DEALER: { bg: "rgba(46,125,50,0.14)", fg: "#1b5e20" },
  FARMER: { bg: "rgba(249,168,37,0.18)", fg: "#8d6e00" },
  EXTERNAL: { bg: "rgba(120,144,156,0.18)", fg: "text.secondary" },
};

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
  const canRelease = can("users.release_device");
  const toast = useToast();
  const [user, setUser] = useState<UserRecord | null>(null);
  const [confirmRelease, setConfirmRelease] = useState(false);
  const [releasing, setReleasing] = useState(false);

  async function release() {
    if (!user) return;
    setReleasing(true);
    try {
      await releaseUserDevice(user.id);
      setUser({ ...user, device_bound: false, device_bound_at: null });
      toast.success("Phone released.", {
        description: `${user.name} must confirm a code on the next phone sign-in.`,
      });
      setConfirmRelease(false);
    } catch {
      toast.error("Could not release the phone.");
    } finally {
      setReleasing(false);
    }
  }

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
            <Field label="Account type">
              <Chip
                size="small"
                label={USER_TYPE_LABEL[user.user_type]}
                sx={{
                  fontSize: 11.5,
                  fontWeight: 700,
                  height: 24,
                  bgcolor: USER_TYPE_TONE[user.user_type].bg,
                  color: USER_TYPE_TONE[user.user_type].fg,
                }}
              />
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
            <Divider />
            {/* A phone that has signed in owns the account, and the phone
                belongs to that account only. A handed-over or lost phone
                needs this to be let go before anyone else can sign in. */}
            <Field label="Phone">
              <Stack direction="row" spacing={1.5} alignItems="center" sx={{ flexWrap: "wrap", gap: 1 }}>
                <Typography color={user.device_bound ? "text.primary" : "text.secondary"}>
                  {user.device_bound
                    ? `Bound${user.device_bound_at ? ` since ${new Date(user.device_bound_at).toLocaleString()}` : ""}`
                    : "No phone bound"}
                </Typography>
                {user.device_bound && canRelease && (
                  <Button
                    size="small"
                    variant="outlined"
                    color="error"
                    startIcon={<PhonelinkEraseIcon />}
                    onClick={() => setConfirmRelease(true)}
                  >
                    Release phone
                  </Button>
                )}
              </Stack>
            </Field>
          </Stack>
        </CardContent>
      </Card>
      <ConfirmDialog
        open={confirmRelease}
        title="Release this phone?"
        message={`${user.name} is signed out of the phone. The phone can then be used by another user. ${user.name} confirms a code on the next phone sign-in.`}
        confirmLabel="Release phone"
        loading={releasing}
        onConfirm={() => void release()}
        onClose={() => setConfirmRelease(false)}
      />
    </>
  );
}
