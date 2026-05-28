import { useEffect, useState } from "react";
import { useForm, type Resolver } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import axios from "axios";
import { useNavigate } from "react-router-dom";
import { Alert, Box, Button, Card, CardContent, MenuItem, Stack, TextField } from "@mui/material";
import FormField from "../../../components/resource/FormField";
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
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<UserFormValues>({
    resolver: zodResolver(userSchema(mode)) as Resolver<UserFormValues>,
    defaultValues: { name: "", email: "", role: "", password: "", ...defaultValues },
  });

  useEffect(() => {
    listRoles()
      .then(setRoles)
      .catch(() => setRoles([]));
  }, []);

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
            setError(field as keyof UserFormValues, { message: messages[0] });
          });
        }
        setFormError(data?.message ?? "Could not save the user.");
      } else {
        setFormError("Unexpected error. Please try again.");
      }
    }
  };

  return (
    <Card sx={{ maxWidth: 560 }}>
      <CardContent sx={{ p: 3 }}>
        {formError && (
          <Alert severity="error" sx={{ mb: 2.5 }}>
            {formError}
          </Alert>
        )}
        <Box component="form" onSubmit={handleSubmit(submit)}>
          <Stack spacing={2.25}>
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

            <FormField label="Role" required error={errors.role?.message}>
              <TextField
                select
                hiddenLabel
                fullWidth
                defaultValue={defaultValues.role ?? ""}
                SelectProps={{ displayEmpty: true }}
                {...register("role")}
                error={Boolean(errors.role)}
              >
                <MenuItem value="" disabled>
                  <Box component="span" sx={{ color: "text.disabled" }}>
                    Select a role
                  </Box>
                </MenuItem>
                {roles.map((role) => (
                  <MenuItem key={role} value={role} sx={{ textTransform: "capitalize" }}>
                    {role}
                  </MenuItem>
                ))}
              </TextField>
            </FormField>

            <FormField
              label={mode === "create" ? "Password" : "New password"}
              required={mode === "create"}
              error={errors.password?.message}
              hint={mode === "edit" ? "Leave blank to keep the current password." : undefined}
            >
              <TextField
                hiddenLabel
                fullWidth
                type="password"
                placeholder="••••••••"
                {...register("password")}
                error={Boolean(errors.password)}
              />
            </FormField>

            <Stack direction="row" spacing={1.5} sx={{ pt: 1 }}>
              <Button type="submit" variant="contained" disabled={isSubmitting}>
                {isSubmitting ? "Saving…" : submitLabel}
              </Button>
              <Button type="button" variant="text" color="inherit" onClick={() => navigate("/users")}>
                Cancel
              </Button>
            </Stack>
          </Stack>
        </Box>
      </CardContent>
    </Card>
  );
}
