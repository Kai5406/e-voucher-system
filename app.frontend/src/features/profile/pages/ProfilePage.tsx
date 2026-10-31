import { useEffect, useState } from "react";
import {
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  Divider,
  Stack,
  Tab,
  Tabs,
  TextField,
  Typography,
} from "@mui/material";
import axios from "axios";
import PageHeader from "../../../components/resource/PageHeader";
import FormField from "../../../components/resource/FormField";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { changePassword, updateProfile } from "../api";
import TwoFactorCard from "../components/TwoFactorCard";

type ProfileTab = "profile" | "security" | "permissions";

export default function ProfilePage() {
  const { user, updateSessionUser } = useAuth();
  const toast = useToast();
  const [tab, setTab] = useState<ProfileTab>("profile");

  const [name, setName] = useState(user?.name ?? "");
  const [email, setEmail] = useState(user?.email ?? "");
  const [profileSaving, setProfileSaving] = useState(false);
  const [profileErrors, setProfileErrors] = useState<Record<string, string>>({});

  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [passwordSaving, setPasswordSaving] = useState(false);
  const [passwordErrors, setPasswordErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    setName(user?.name ?? "");
    setEmail(user?.email ?? "");
  }, [user]);

  if (!user) return null;

  const profileDirty = name !== user.name || email !== user.email;

  const submitProfile = async () => {
    setProfileSaving(true);
    setProfileErrors({});
    try {
      const updated = await updateProfile({ name: name.trim(), email: email.trim() });
      updateSessionUser({ name: updated.name, email: updated.email });
      toast.success("Profile updated.");
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        if (data?.errors) {
          const flat: Record<string, string> = {};
          Object.entries(data.errors).forEach(([k, v]) => {
            flat[k] = v[0] ?? "";
          });
          setProfileErrors(flat);
        }
        toast.error("Unable to update profile.", { description: data?.message });
      } else {
        toast.error("Unexpected error.");
      }
    } finally {
      setProfileSaving(false);
    }
  };

  const submitPassword = async () => {
    setPasswordSaving(true);
    setPasswordErrors({});
    try {
      await changePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });
      setCurrentPassword("");
      setNewPassword("");
      setConfirmPassword("");
      toast.success("Password changed.", { description: "Use the new password the next time you sign in." });
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        if (data?.errors) {
          const flat: Record<string, string> = {};
          Object.entries(data.errors).forEach(([k, v]) => {
            flat[k] = v[0] ?? "";
          });
          setPasswordErrors(flat);
        }
        toast.error("Unable to change password.", { description: data?.message });
      } else {
        toast.error("Unexpected error.");
      }
    } finally {
      setPasswordSaving(false);
    }
  };

  return (
    <>
      <PageHeader title="My profile" subtitle={`Signed in as ${user.email}`} />

      <Tabs
        value={tab}
        onChange={(_e, v: ProfileTab) => setTab(v)}
        sx={{
          mb: 2,
          minHeight: 36,
          "& .MuiTab-root": { minHeight: 36, fontSize: 12.5, fontWeight: 600, textTransform: "none" },
        }}
      >
        <Tab value="profile" label="Profile" />
        <Tab value="security" label="Security" />
        <Tab value="permissions" label="My access" />
      </Tabs>

      {tab === "profile" && (
        <Card sx={{ maxWidth: 560 }}>
          <CardContent sx={{ p: 3 }}>
            <Stack spacing={2.25}>
              <FormField label="Full name" required error={profileErrors.name}>
                <TextField
                  hiddenLabel
                  fullWidth
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  error={Boolean(profileErrors.name)}
                />
              </FormField>
              <FormField label="Email address" required error={profileErrors.email}>
                <TextField
                  hiddenLabel
                  fullWidth
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  error={Boolean(profileErrors.email)}
                />
              </FormField>
              <Stack direction="row" spacing={1.5} sx={{ pt: 0.5 }}>
                <Button
                  variant="contained"
                  disabled={!profileDirty || profileSaving || !name.trim() || !email.trim()}
                  onClick={() => void submitProfile()}
                >
                  {profileSaving ? "Saving…" : "Save changes"}
                </Button>
                <Button
                  variant="text"
                  color="inherit"
                  disabled={!profileDirty || profileSaving}
                  onClick={() => {
                    setName(user.name);
                    setEmail(user.email);
                    setProfileErrors({});
                  }}
                >
                  Discard
                </Button>
              </Stack>
            </Stack>
          </CardContent>
        </Card>
      )}

      {tab === "security" && (
        <Stack spacing={3}>
        <Card sx={{ maxWidth: 560 }}>
          <CardContent sx={{ p: 3 }}>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
                mb: 1.5,
              }}
            >
              Change password
            </Typography>
            <Stack spacing={2.25}>
              <FormField label="Current password" required error={passwordErrors.current_password}>
                <TextField
                  hiddenLabel
                  fullWidth
                  type="password"
                  autoComplete="current-password"
                  value={currentPassword}
                  onChange={(e) => setCurrentPassword(e.target.value)}
                  error={Boolean(passwordErrors.current_password)}
                />
              </FormField>
              <FormField
                label="New password"
                required
                error={passwordErrors.password}
                hint="At least 8 characters. Must be different from your current password."
              >
                <TextField
                  hiddenLabel
                  fullWidth
                  type="password"
                  autoComplete="new-password"
                  value={newPassword}
                  onChange={(e) => setNewPassword(e.target.value)}
                  error={Boolean(passwordErrors.password)}
                />
              </FormField>
              <FormField
                label="Confirm new password"
                required
                error={
                  confirmPassword && newPassword && confirmPassword !== newPassword
                    ? "Passwords do not match."
                    : undefined
                }
              >
                <TextField
                  hiddenLabel
                  fullWidth
                  type="password"
                  autoComplete="new-password"
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  error={Boolean(
                    confirmPassword && newPassword && confirmPassword !== newPassword,
                  )}
                />
              </FormField>
              <Stack direction="row" spacing={1.5} sx={{ pt: 0.5 }}>
                <Button
                  variant="contained"
                  disabled={
                    passwordSaving ||
                    !currentPassword ||
                    !newPassword ||
                    newPassword !== confirmPassword ||
                    newPassword.length < 8
                  }
                  onClick={() => void submitPassword()}
                >
                  {passwordSaving ? "Saving…" : "Change password"}
                </Button>
              </Stack>
            </Stack>
          </CardContent>
        </Card>
        <TwoFactorCard />
        </Stack>
      )}

      {tab === "permissions" && (
        <Card sx={{ maxWidth: 720 }}>
          <CardContent sx={{ p: 3 }}>
            <Box sx={{ mb: 2.5 }}>
              <Typography
                sx={{
                  fontSize: 11,
                  fontWeight: 700,
                  letterSpacing: 0.6,
                  textTransform: "uppercase",
                  color: "text.secondary",
                  mb: 1,
                }}
              >
                Your roles
              </Typography>
              {(user.roles ?? []).length === 0 ? (
                <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
                  No roles assigned. Contact an administrator.
                </Typography>
              ) : (
                <Stack direction="row" spacing={0.75} sx={{ flexWrap: "wrap", gap: 0.75 }}>
                  {user.roles.map((role) => (
                    <Chip
                      key={role}
                      label={role}
                      size="small"
                      sx={{ textTransform: "capitalize", fontWeight: 600 }}
                    />
                  ))}
                </Stack>
              )}
            </Box>
            <Divider sx={{ my: 2 }} />
            <Box>
              <Typography
                sx={{
                  fontSize: 11,
                  fontWeight: 700,
                  letterSpacing: 0.6,
                  textTransform: "uppercase",
                  color: "text.secondary",
                  mb: 1,
                }}
              >
                Effective permissions ({user.permissions.length})
              </Typography>
              {user.permissions.length === 0 ? (
                <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
                  Your assigned roles do not grant any permissions.
                </Typography>
              ) : (
                <Stack direction="row" spacing={0.5} sx={{ flexWrap: "wrap", gap: 0.5 }}>
                  {[...user.permissions].sort().map((perm) => (
                    <Chip
                      key={perm}
                      label={perm}
                      size="small"
                      variant="outlined"
                      sx={{ fontSize: 11, fontFamily: "monospace" }}
                    />
                  ))}
                </Stack>
              )}
            </Box>
          </CardContent>
        </Card>
      )}
    </>
  );
}
