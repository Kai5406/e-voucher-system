import { useEffect, useState } from "react";
import { Controller, useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import {
  Alert,
  Autocomplete,
  Box,
  Chip,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import AccountCircleIcon from "@mui/icons-material/esm/AccountCircle";
import VpnKeyIcon from "@mui/icons-material/esm/VpnKey";
import AdminPanelSettingsIcon from "@mui/icons-material/esm/AdminPanelSettings";
import LightbulbOutlinedIcon from "@mui/icons-material/esm/LightbulbOutlined";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell } from "../../../components/form";
import { userSchema, type UserFormValues } from "../schema";
import { listRoles } from "../api";

interface UserFormProps {
  mode: "create" | "edit";
  defaultValues: Partial<UserFormValues>;
  submitLabel: string;
  onSubmit: (values: UserFormValues) => Promise<void>;
}

export default function UserForm({ mode, defaultValues, submitLabel, onSubmit }: UserFormProps) {
  const navigate = useNavigate();
  const [roles, setRoles] = useState<string[]>([]);
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    control,
    handleSubmit,
    watch,
    setError,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<UserFormValues>({
    resolver: zodResolver(userSchema(mode)) as Resolver<UserFormValues>,
    defaultValues: { name: "", email: "", roles: [], password: "", ...defaultValues },
  });

  useEffect(() => {
    listRoles()
      .then(setRoles)
      .catch(() => setRoles([]));
  }, []);

  const selectedRoles = watch("roles") ?? [];

  const submit = async (values: UserFormValues) => {
    setFormError(null);
    try {
      await onSubmit(values);
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        if (data?.errors) {
          Object.entries(data.errors).forEach(([field, messages]) => {
            const key = field.startsWith("roles") ? "roles" : field;
            setError(key as keyof UserFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the user.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Box component="form" onSubmit={handleSubmit(submit)}>
      <FormShell
        banner={formError ? <Alert severity="error">{formError}</Alert> : null}
        sidebar={<UserFormSidebar roles={selectedRoles} mode={mode} />}
        submitLabel={submitLabel}
        onCancel={() => navigate("/users")}
        submitting={isSubmitting}
        submitDisabled={mode === "edit" && !isDirty}
        bannerHint={isDirty ? "Unsaved changes" : undefined}
      >
        <FormSection
          icon={AccountCircleIcon}
          title="Identity"
          description="Who this user is — name shows up everywhere they appear, email is the sign-in handle."
        >
          <FieldGrid cols={2}>
            <FormField label="Full name" required error={errors.name?.message}>
              <TextField
                hiddenLabel
                fullWidth
                placeholder="e.g. Mary Banda"
                {...register("name")}
                error={Boolean(errors.name)}
              />
            </FormField>
            <FormField label="Email address" required error={errors.email?.message}>
              <TextField
                hiddenLabel
                fullWidth
                type="email"
                placeholder="name@e-voucher.gov.mw"
                {...register("email")}
                error={Boolean(errors.email)}
              />
            </FormField>
          </FieldGrid>
        </FormSection>

        <FormSection
          icon={AdminPanelSettingsIcon}
          title="Roles"
          description="A user can hold one or many roles. Their effective permissions are the union of every role's grants."
        >
          <Controller
            name="roles"
            control={control}
            render={({ field }) => (
              <FormField label="Assigned roles" hideLabel required error={errors.roles?.message}>
                <Autocomplete
                  multiple
                  options={roles}
                  value={field.value ?? []}
                  onChange={(_event, value) => field.onChange(value)}
                  disableCloseOnSelect
                  size="small"
                  renderTags={(value, getTagProps) =>
                    value.map((option, index) => {
                      const { key, ...tagProps } = getTagProps({ index });
                      return (
                        <Chip
                          key={key}
                          {...tagProps}
                          size="small"
                          label={option}
                          sx={{ textTransform: "capitalize", fontSize: 11.5, height: 22, fontWeight: 600 }}
                        />
                      );
                    })
                  }
                  renderInput={(params) => (
                    <TextField
                      {...params}
                      hiddenLabel
                      placeholder={
                        (field.value ?? []).length === 0 ? "Pick one or more roles" : ""
                      }
                      error={Boolean(errors.roles)}
                    />
                  )}
                  sx={{ "& .MuiOutlinedInput-root": { py: 0.5 } }}
                />
              </FormField>
            )}
          />
        </FormSection>

        <FormSection
          icon={VpnKeyIcon}
          title={mode === "create" ? "Initial password" : "Change password"}
          description={
            mode === "create"
              ? "Set the password the user will sign in with. They can change it themselves later from their profile."
              : "Leave blank to keep the current password. Otherwise, must be at least 8 characters."
          }
        >
          <FormField
            label={mode === "create" ? "Password" : "New password"}
            hideLabel
            required={mode === "create"}
            error={errors.password?.message}
            hint={mode === "edit" ? "Leave blank to keep the current password." : "At least 8 characters."}
          >
            <TextField
              hiddenLabel
              fullWidth
              type="password"
              autoComplete="new-password"
              placeholder="••••••••"
              {...register("password")}
              error={Boolean(errors.password)}
            />
          </FormField>
        </FormSection>
      </FormShell>
    </Box>
  );
}

// Internal helper to keep FormField wrapping consistent — `hideLabel` becomes
// optional even though our FormField doesn't natively support it. We render
// the FormField with an empty label when hideLabel is true.
type FormFieldExtraProps = React.ComponentProps<typeof FormField> & { hideLabel?: boolean };
function HiddenLabelField(_: FormFieldExtraProps) {
  return null;
}
// Suppress unused warning if not used — pattern-prep only.
void HiddenLabelField;

function UserFormSidebar({ roles, mode }: { roles: string[]; mode: "create" | "edit" }) {
  return (
    <>
      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          overflow: "hidden",
        }}
      >
        <Box sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider", bgcolor: "rgba(46,125,32,0.04)" }}>
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
            }}
          >
            Effective access
          </Typography>
        </Box>
        <Box sx={{ p: 2.5 }}>
          {roles.length === 0 ? (
            <Typography sx={{ fontSize: 12.5, color: "text.disabled" }}>
              No roles assigned yet. This user will be able to sign in but won't see anything until
              you give them at least one role.
            </Typography>
          ) : (
            <Stack gap={1}>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                User will hold{" "}
                <Box component="span" sx={{ fontWeight: 700, color: "text.primary" }}>
                  {roles.length}
                </Box>{" "}
                role{roles.length === 1 ? "" : "s"}.
              </Typography>
              <Stack direction="row" gap={0.5} sx={{ flexWrap: "wrap" }}>
                {roles.map((r) => (
                  <Chip
                    key={r}
                    label={r}
                    size="small"
                    sx={{ textTransform: "capitalize", fontWeight: 600, fontSize: 11.5, height: 22 }}
                  />
                ))}
              </Stack>
            </Stack>
          )}
        </Box>
      </Box>

      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          p: 2.5,
        }}
      >
        <Stack direction="row" alignItems="flex-start" gap={1.25}>
          <Box
            sx={{
              width: 28,
              height: 28,
              borderRadius: 1.25,
              display: "grid",
              placeItems: "center",
              bgcolor: "rgba(249,168,37,0.14)",
              color: "#8d6e00",
              flexShrink: 0,
            }}
          >
            <LightbulbOutlinedIcon sx={{ fontSize: 16 }} />
          </Box>
          <Box sx={{ lineHeight: 1.4 }}>
            <Typography sx={{ fontSize: 12.5, fontWeight: 700, color: "text.primary" }}>
              {mode === "create" ? "After creation" : "Permissions"}
            </Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.5 }}>
              {mode === "create"
                ? "Tell the user to sign in once and immediately change their password from their profile page."
                : "Permissions flow from role assignments. To grant or revoke a permission, edit it on the role itself in the Roles & Permissions matrix."}
            </Typography>
          </Box>
        </Stack>
      </Box>
    </>
  );
}
