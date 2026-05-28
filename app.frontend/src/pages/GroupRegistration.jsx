import React, { useEffect, useState } from "react";
import {
  Paper,
  Typography,
  Grid,
  TextField,
  Button,
  Stack,
  Alert,
  Divider,
  MenuItem,
  IconButton
} from "@mui/material";

import AddIcon from "@mui/icons-material/esm/Add";
import DeleteIcon from "@mui/icons-material/esm/Delete";

import { useForm, useFieldArray } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";

import { apiGet, apiPost } from "../services/api.js";

const NATIONAL_ID_REGEX = /^[A-Za-z0-9]{8}$/;
const PHONE_REGEX = /^[0-9]{10}$/;

const memberSchema = yup.object({
  fullName: yup.string().required("Member name is required"),
  nationalId: yup
    .string()
    .required("National ID is required")
    .matches(NATIONAL_ID_REGEX, "National ID must be 8 alphanumeric characters"),
  phone: yup
    .string()
    .required("Phone is required")
    .matches(PHONE_REGEX, "Phone must be exactly 10 digits"),
  age: yup
    .number()
    .typeError("Age must be a number")
    .min(0)
    .max(120)
    .required("Age is required"),
  disabilityStatus: yup.string().required("Disability status is required"),
});

const schema = yup.object({
  name: yup.string().required("Group name is required"),
  district: yup.string().required("District is required"),
  epa: yup.string().required("EPA is required"),
  section: yup.string().required("Section is required"),

  // REMOVED leaderName & leaderPhone from schema

  // Chairman
  chairmanFullName: yup.string().required("Chairman full name is required"),
  chairmanPhone: yup
    .string()
    .required("Chairman phone is required")
    .matches(PHONE_REGEX, "Phone must be exactly 10 digits"),
  chairmanNationalId: yup
    .string()
    .required("Chairman National ID is required")
    .matches(NATIONAL_ID_REGEX, "National ID must be 8 alphanumeric characters"),
  chairmanThumbRef: yup.string().required("Chairman thumb reference is required"),

  // Secretary
  secretaryFullName: yup.string().required("Secretary full name is required"),
  secretaryPhone: yup
    .string()
    .required("Secretary phone is required")
    .matches(PHONE_REGEX, "Phone must be exactly 10 digits"),
  secretaryNationalId: yup
    .string()
    .required("Secretary National ID is required")
    .matches(NATIONAL_ID_REGEX, "National ID must be 8 alphanumeric characters"),
  secretaryThumbRef: yup.string().required("Secretary thumb reference is required"),

  // Treasurer
  treasurerFullName: yup.string().required("Treasurer full name is required"),
  treasurerPhone: yup
    .string()
    .required("Treasurer phone is required")
    .matches(PHONE_REGEX, "Phone must be exactly 10 digits"),
  treasurerNationalId: yup
    .string()
    .required("Treasurer National ID is required")
    .matches(NATIONAL_ID_REGEX, "National ID must be 8 alphanumeric characters"),
  treasurerThumbRef: yup.string().required("Treasurer thumb reference is required"),

  members: yup.array().of(memberSchema).default([]),
});

export default function GroupRegistration() {
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);
  const [groups, setGroups] = useState([]);

  const {
    register,
    handleSubmit,
    reset,
    control,
    formState: { errors, isSubmitting }
  } = useForm({
    resolver: yupResolver(schema),
    defaultValues: { members: [], disabilityStatus: "None" }
  });

  const { fields, append, remove } = useFieldArray({
    control,
    name: "members"
  });

  const load = async () => {
    const res = await apiGet("/groups");
    setGroups(res.data);
  };

  useEffect(() => {
    load();
  }, []);

  const onSubmit = async (data) => {
    try {
      setSuccess(null);
      setError(null);

      const payload = { ...data }; // leaderName/leaderPhone no longer exist

      const res = await apiPost("/groups", payload);

      setSuccess(`Registered group: ${res.data.name} (Group ID: ${res.data.id})`);

      reset({ members: [] });
      load();
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Registration failed");
    }
  };

  const addMember = () =>
    append({
      fullName: "",
      nationalId: "",
      phone: "",
      age: "",
      disabilityStatus: "None",
    });

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Group Registration
      </Typography>

      <Divider sx={{ my: 2 }} />

      {success && (
        <Alert severity="success" sx={{ mb: 2 }}>
          {success}
        </Alert>
      )}

      {error && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {error}
        </Alert>
      )}

      <form onSubmit={handleSubmit(onSubmit)}>
        <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>
          Group Information
        </Typography>

        <Grid container spacing={2} sx={{ mb: 3 }}>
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

          {/* REMOVED Group Leader Name and Leader Phone fields here */}
        </Grid>

        <Divider sx={{ my: 2 }} />

        <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>
          Chairman Details
        </Typography>

        <Grid container spacing={2} sx={{ mb: 3 }}>
          <Grid item xs={12} md={6}>
            <TextField
              label="Full Name"
              fullWidth
              {...register("chairmanFullName")}
              error={!!errors.chairmanFullName}
              helperText={errors.chairmanFullName?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Phone Number"
              fullWidth
              inputProps={{ maxLength: 10 }}
              {...register("chairmanPhone")}
              error={!!errors.chairmanPhone}
              helperText={errors.chairmanPhone?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="National ID"
              fullWidth
              inputProps={{ maxLength: 8 }}
              {...register("chairmanNationalId")}
              error={!!errors.chairmanNationalId}
              helperText={errors.chairmanNationalId?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Thumb Reference"
              fullWidth
              {...register("chairmanThumbRef")}
              error={!!errors.chairmanThumbRef}
              helperText={errors.chairmanThumbRef?.message}
            />
          </Grid>
        </Grid>

        <Divider sx={{ my: 2 }} />

        <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>
          Secretary Details
        </Typography>

        <Grid container spacing={2} sx={{ mb: 3 }}>
          <Grid item xs={12} md={6}>
            <TextField
              label="Full Name"
              fullWidth
              {...register("secretaryFullName")}
              error={!!errors.secretaryFullName}
              helperText={errors.secretaryFullName?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Phone Number"
              fullWidth
              inputProps={{ maxLength: 10 }}
              {...register("secretaryPhone")}
              error={!!errors.secretaryPhone}
              helperText={errors.secretaryPhone?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="National ID"
              fullWidth
              inputProps={{ maxLength: 8 }}
              {...register("secretaryNationalId")}
              error={!!errors.secretaryNationalId}
              helperText={errors.secretaryNationalId?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Thumb Reference"
              fullWidth
              {...register("secretaryThumbRef")}
              error={!!errors.secretaryThumbRef}
              helperText={errors.secretaryThumbRef?.message}
            />
          </Grid>
        </Grid>

        <Divider sx={{ my: 2 }} />

        <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>
          Treasurer Details
        </Typography>

        <Grid container spacing={2} sx={{ mb: 3 }}>
          <Grid item xs={12} md={6}>
            <TextField
              label="Full Name"
              fullWidth
              {...register("treasurerFullName")}
              error={!!errors.treasurerFullName}
              helperText={errors.treasurerFullName?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Phone Number"
              fullWidth
              inputProps={{ maxLength: 10 }}
              {...register("treasurerPhone")}
              error={!!errors.treasurerPhone}
              helperText={errors.treasurerPhone?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="National ID"
              fullWidth
              inputProps={{ maxLength: 8 }}
              {...register("treasurerNationalId")}
              error={!!errors.treasurerNationalId}
              helperText={errors.treasurerNationalId?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Thumb Reference"
              fullWidth
              {...register("treasurerThumbRef")}
              error={!!errors.treasurerThumbRef}
              helperText={errors.treasurerThumbRef?.message}
            />
          </Grid>
        </Grid>

        <Divider sx={{ my: 2 }} />

        <Stack direction="row" spacing={1} sx={{ alignItems: "center" }}>
          <Typography variant="subtitle1">
            Group Members
          </Typography>

          <IconButton onClick={addMember} aria-label="Add member">
            <AddIcon />
          </IconButton>
        </Stack>

        <Stack spacing={2} sx={{ mt: 2 }}>
          {fields.map((f, idx) => (
            <Paper key={f.id} sx={{ p: 2 }} variant="outlined">
              <Stack direction="row" spacing={1} sx={{ alignItems: "center", mb: 1 }}>
                <Typography sx={{ fontWeight: 700 }}>
                  Member #{idx + 1}
                </Typography>
                <IconButton color="error" onClick={() => remove(idx)} aria-label="Remove member">
                  <DeleteIcon />
                </IconButton>
              </Stack>

              <Grid container spacing={2}>
                <Grid item xs={12} md={4}>
                  <TextField label="Full Name" fullWidth {...register(`members.${idx}.fullName`)} />
                </Grid>

                <Grid item xs={12} md={3}>
                  <TextField
                    label="National ID"
                    fullWidth
                    inputProps={{ maxLength: 8 }}
                    {...register(`members.${idx}.nationalId`)}
                  />
                </Grid>

                <Grid item xs={12} md={3}>
                  <TextField
                    label="Phone"
                    fullWidth
                    inputProps={{ maxLength: 10 }}
                    {...register(`members.${idx}.phone`)}
                  />
                </Grid>

                <Grid item xs={12} md={2}>
                  <TextField label="Age" fullWidth {...register(`members.${idx}.age`)} />
                </Grid>

                <Grid item xs={12} md={2}>
                  <TextField
                    select
                    label="Disability"
                    fullWidth
                    defaultValue="None"
                    {...register(`members.${idx}.disabilityStatus`)}
                  >
                    <MenuItem value="None">None</MenuItem>
                    <MenuItem value="Physical">Physical</MenuItem>
                    <MenuItem value="Visual">Visual</MenuItem>
                    <MenuItem value="Hearing">Hearing</MenuItem>
                    <MenuItem value="Other">Other</MenuItem>
                  </TextField>
                </Grid>
              </Grid>
            </Paper>
          ))}
        </Stack>

        <Button sx={{ mt: 3 }} type="submit" variant="contained" disabled={isSubmitting}>
          {isSubmitting ? "Saving..." : "Register Group"}
        </Button>
      </form>
    </Paper>
  );
}