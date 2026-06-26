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
import BusinessCenterIcon from "@mui/icons-material/esm/BusinessCenter";
import StoreIcon from "@mui/icons-material/esm/Store";
import AgricultureIcon from "@mui/icons-material/esm/Agriculture";
import PublicIcon from "@mui/icons-material/esm/Public";
import CategoryIcon from "@mui/icons-material/esm/Category";
import FormField from "../../../components/resource/FormField";
import { FieldGrid, FormSection, FormShell, SegmentedField } from "../../../components/form";
import { userSchema, type UserFormValues } from "../schema";
import { listRoles } from "../api";
import type { UserType } from "../types";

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
    defaultValues: {
      name: "",
      email: "",
      user_type: "INTERNAL",
      roles: [],
      password: "",
      ...defaultValues,
    },
  });

  useEffect(() => {
    listRoles()
      .then(setRoles)
      .catch(() => setRoles([]));
  }, []);

  const selectedRoles = watch("roles") ?? [];
  const selectedType = watch("user_type");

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
        sidebar={<UserFormSidebar roles={selectedRoles} userType={selectedType} mode={mode} />}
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
          icon={CategoryIcon}
          title="Account type"
          description="What kind of person this account is for. Independent of roles — type classifies the human, roles control what they can do. Most accounts are Internal; pick Dealer for an agro-dealer who needs to be linked to a shop."
        >
          <Controller
            name="user_type"
            control={control}
            render={({ field }) => (
              <SegmentedField<UserType>
                label="Account type"
                hideLabel
                value={field.value}
                onChange={field.onChange}
                error={errors.user_type?.message}
                variant="card"
                options={[
                  {
                    value: "INTERNAL",
                    label: "Internal staff",
                    description: "Programme team — ministry, NGO, M&E, admins.",
                    icon: BusinessCenterIcon,
                  },
                  {
                    value: "DEALER",
                    label: "Agro-dealer",
                    description: "Shop owner / operator. Linkable to one AgroDealer record; routed to the redemption portal at login.",
                    icon: StoreIcon,
                  },
                  {
                    value: "FARMER",
                    label: "Farmer",
                    description: "Beneficiary. Reserved — no farmer logins yet.",
                    icon: AgricultureIcon,
                  },
                  {
                    value: "EXTERNAL",
                    label: "External partner",
                    description: "Donor, auditor, or partner with view-only access.",
                    icon: PublicIcon,
                  },
                ]}
              />
            )}
          />
        </FormSection>

        <FormSection
          icon={AdminPanelSettingsIcon}
          title="Roles"
          description="A user can hold one or many roles. Their effective permissions are the union of every role's grants — independent of the account type above."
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

const USER_TYPE_LABEL: Record<UserType, string> = {
  INTERNAL: "Internal staff",
  DEALER: "Agro-dealer",
  FARMER: "Farmer",
  EXTERNAL: "External partner",
};

const USER_TYPE_TONE: Record<UserType, { bg: string; fg: string }> = {
  INTERNAL: { bg: "rgba(0,110,182,0.12)", fg: "#004f88" },
  DEALER: { bg: "rgba(46,125,50,0.14)", fg: "#1b5e20" },
  FARMER: { bg: "rgba(249,168,37,0.18)", fg: "#8d6e00" },
  EXTERNAL: { bg: "rgba(120,144,156,0.18)", fg: "#37474f" },
};

function UserFormSidebar({
  roles,
  userType,
  mode,
}: {
  roles: string[];
  userType: UserType;
  mode: "create" | "edit";
}) {
  // Soft warning: a DEALER account without the `dealer` role can sign in but
  // won't be able to redeem. Surface it; don't block — admins may use a
  // custom role with redemptions.create instead.
  const dealerNeedsRole = userType === "DEALER" && !roles.some((r) => r.toLowerCase() === "dealer");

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
        <Box sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider", bgcolor: "rgba(0,110,182,0.04)" }}>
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
          <Stack direction="row" gap={1} alignItems="center" sx={{ mb: 1.5 }}>
            <Typography sx={{ fontSize: 11.5, fontWeight: 700, color: "text.secondary" }}>
              Type
            </Typography>
            <Chip
              size="small"
              label={USER_TYPE_LABEL[userType]}
              sx={{
                fontSize: 11,
                fontWeight: 700,
                height: 20,
                bgcolor: USER_TYPE_TONE[userType].bg,
                color: USER_TYPE_TONE[userType].fg,
                "& .MuiChip-label": { px: 0.85 },
              }}
            />
          </Stack>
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
          {dealerNeedsRole && (
            <Typography
              sx={{
                mt: 1.5,
                fontSize: 11.5,
                color: "#8d6e00",
                bgcolor: "rgba(249,168,37,0.10)",
                borderLeft: 3,
                borderColor: "#f9a825",
                px: 1,
                py: 0.75,
                borderRadius: 0.5,
                lineHeight: 1.4,
              }}
            >
              Dealer-type account without the <strong>dealer</strong> role — they'll be linkable to
              a shop but won't be able to redeem until a role with the Redeem vouchers permission
              is assigned.
            </Typography>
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
