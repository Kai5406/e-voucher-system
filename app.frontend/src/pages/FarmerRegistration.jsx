import React, { useEffect, useMemo, useState } from "react";
import {
  Paper,
  Typography,
  Grid,
  TextField,
  Button,
  Stack,
  Alert,
  MenuItem,
  Divider,
  InputAdornment,
  IconButton,
} from "@mui/material";
import SearchIcon from "@mui/icons-material/esm/Search";
import { useForm } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";
import { apiGet, apiPost } from "../services/api.js";

const NATIONAL_ID_REGEX = /^[A-Za-z0-9]{8}$/; // 8-char alphanumeric
const PHONE_REGEX = /^[0-9]{10}$/; // 10 digits

const schema = yup.object({
  groupId: yup.string().required("Group is required"),
  fullName: yup.string().required("Full name is required"),
  nationalId: yup
    .string()
    .required("National ID is required")
    .matches(
      NATIONAL_ID_REGEX,
      "National ID must be exactly 8 alphanumeric characters (letters/numbers)"
    ),
  phone: yup
    .string()
    .required("Phone is required")
    .matches(PHONE_REGEX, "Phone number must be exactly 10 digits"),
  age: yup
    .number()
    .typeError("Age must be a number")
    .min(0, "Age must be 0 or greater")
    .max(120, "Age must be 120 or less")
    .required("Age is required"),
  disabilityStatus: yup.string().required("Disability status is required"),
  householdSize: yup
    .number()
    .typeError("Household size must be a number")
    .min(1)
    .required(),
  farmSize: yup
    .number()
    .typeError("Farm size must be a number")
    .min(0.1)
    .required(),
  biometricThumbId: yup.string().required("Thumb/biometric reference is required"),
});

export default function FarmerRegistration() {
  const [groups, setGroups] = useState([]);
  const [success, setSuccess] = useState(null);
  const [error, setError] = useState(null);

  const [searching, setSearching] = useState(false);
  const [dedupResult, setDedupResult] = useState(null); // {found, farmer}

  const {
    register,
    handleSubmit,
    reset,
    getValues,
    setValue,
    watch,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: yupResolver(schema),
    defaultValues: { disabilityStatus: "None" },
  });

  useEffect(() => {
    (async () => {
      const res = await apiGet("/groups");
      setGroups(res.data);
    })();
  }, []);

  const groupOptions = useMemo(() => groups || [], [groups]);
  const selectedGroupId = watch("groupId");
  const selectedGroup = useMemo(
    () => groupOptions.find((g) => g.id === selectedGroupId),
    [groupOptions, selectedGroupId]
  );

  const runDedupSearch = async () => {
    const nationalId = String(getValues("nationalId") || "").trim();
    setDedupResult(null);
    setSuccess(null);
    setError(null);

    if (!nationalId) {
      setError("Enter a National ID to search first.");
      return;
    }

    setSearching(true);
    try {
      const res = await apiGet("/farmers/search", { nationalId });
      setDedupResult(res.data);
      if (res.data?.found) {
        setError("Duplicate found: a farmer is already registered with this National ID.");
      } else {
        setSuccess("No duplicate found for this National ID. You can proceed to register.");
      }
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Search failed.");
    } finally {
      setSearching(false);
    }
  };

  const fillFromDuplicate = () => {
    const f = dedupResult?.farmer;
    if (!f) return;
    setValue("fullName", f.fullName || "");
    setValue("phone", f.phone || "");
    setValue("age", f.age || "");
    setValue("disabilityStatus", f.disabilityStatus || "None");
    setValue("householdSize", f.householdSize || "");
    setValue("farmSize", f.farmSize || "");
    setValue("biometricThumbId", f.biometricThumbId || "");
    setValue("groupId", f.groupId || "");
  };

  const onSubmit = async (data) => {
    setSuccess(null);
    setError(null);

    if (dedupResult?.found) {
      setError("Cannot register: duplicate National ID exists. Use a different National ID.");
      return;
    }

    // Optional: attach district/epa/section from selected group so backend still receives them if needed
    const payload = {
      ...data,
      district: selectedGroup?.district,
      epa: selectedGroup?.epa,
      section: selectedGroup?.section,
    };

    try {
      const res = await apiPost("/farmers", payload);
      setSuccess(`Registered farmer: ${res.data.fullName} (Farmer ID: ${res.data.id})`);
      setDedupResult(null);
      reset({ disabilityStatus: "None" });
    } catch (e) {
      setError(e?.response?.data?.message || e.message || "Failed to register farmer.");
    }
  };

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Farmer Registration
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Register farmers under organized groups. Use National ID search to prevent duplicates.
      </Typography>

      <Divider sx={{ mb: 2 }} />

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

      {dedupResult?.found && dedupResult?.farmer && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          Duplicate farmer found: <b>{dedupResult.farmer.fullName}</b> (Farmer ID:{" "}
          {dedupResult.farmer.id}). You can load their details into the form.
          <Button size="small" sx={{ ml: 2 }} variant="outlined" onClick={fillFromDuplicate}>
            Load details
          </Button>
        </Alert>
      )}

      <form onSubmit={handleSubmit(onSubmit)}>
        <Grid container spacing={2}>
          <Grid item xs={12} md={6}>
            <TextField
              select
              label="Farmer Group"
              fullWidth
              {...register("groupId")}
              error={!!errors.groupId}
              helperText={errors.groupId?.message}
            >
              {groupOptions.map((g) => (
                <MenuItem key={g.id} value={g.id}>
                  {g.name} 
                </MenuItem>
              ))}
            </TextField>
            <Typography variant="caption" color="text.secondary">
              Selected Group ID: <b>{selectedGroup?.id || "-"}</b>
            </Typography>
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="National ID (8 characters)"
              fullWidth
              inputProps={{ maxLength: 8 }}
              {...register("nationalId")}
              error={!!errors.nationalId}
              helperText={errors.nationalId?.message}
              InputProps={{
                endAdornment: (
                  <InputAdornment position="end">
                    <IconButton onClick={runDedupSearch} disabled={searching}>
                      <SearchIcon />
                    </IconButton>
                  </InputAdornment>
                ),
              }}
            />
            <Typography variant="caption" color="text.secondary">
              Click the search icon to check duplicates before saving.
            </Typography>
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Full Name"
              fullWidth
              {...register("fullName")}
              error={!!errors.fullName}
              helperText={errors.fullName?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Phone Number (10 digits)"
              fullWidth
              inputProps={{ maxLength: 10 }}
              {...register("phone")}
              error={!!errors.phone}
              helperText={errors.phone?.message}
            />
          </Grid>

          <Grid item xs={12} md={3}>
            <TextField
              label="Age"
              fullWidth
              {...register("age")}
              error={!!errors.age}
              helperText={errors.age?.message}
            />
          </Grid>

          <Grid item xs={12} md={3}>
            <TextField
              select
              label="Disability Status"
              fullWidth
              defaultValue="None"
              {...register("disabilityStatus")}
              error={!!errors.disabilityStatus}
              helperText={errors.disabilityStatus?.message}
            >
              <MenuItem value="None">None</MenuItem>
              <MenuItem value="Physical">Physical</MenuItem>
              <MenuItem value="Visual">Visual</MenuItem>
              <MenuItem value="Hearing">Hearing</MenuItem>
              <MenuItem value="Other">Other</MenuItem>
            </TextField>
          </Grid>

          {/* Optional display (not editable) */}
          <Grid item xs={12}>
            <Paper variant="outlined" sx={{ p: 2 }}>
              <Typography variant="subtitle2" sx={{ fontWeight: 700 }}>
                Group Location Details 
              </Typography>
              <Typography variant="body2">
                District: {selectedGroup?.district || "-"}
              </Typography>
              <Typography variant="body2">
                EPA: {selectedGroup?.epa || "-"}
              </Typography>
              <Typography variant="body2">
                Section: {selectedGroup?.section || "-"}
              </Typography>
            </Paper>
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Household Size"
              fullWidth
              {...register("householdSize")}
              error={!!errors.householdSize}
              helperText={errors.householdSize?.message}
            />
          </Grid>

          <Grid item xs={12} md={6}>
            <TextField
              label="Farm Size (hectares)"
              fullWidth
              {...register("farmSize")}
              error={!!errors.farmSize}
              helperText={errors.farmSize?.message}
            />
          </Grid>

          <Grid item xs={12}>
            <TextField
              label="Thumb/Biometric Reference ID"
              fullWidth
              {...register("biometricThumbId")}
              error={!!errors.biometricThumbId}
              helperText={errors.biometricThumbId?.message}
            />
          </Grid>
        </Grid>

        <Stack direction="row" spacing={2} sx={{ mt: 2 }}>
          <Button type="submit" variant="contained" disabled={isSubmitting}>
            {isSubmitting ? "Saving..." : "Register Farmer"}
          </Button>

          <Button
            type="button"
            variant="outlined"
            onClick={() => {
              reset({ disabilityStatus: "None" });
              setDedupResult(null);
              setError(null);
              setSuccess(null);
            }}
          >
            Clear
          </Button>

          <Button type="button" variant="text" onClick={runDedupSearch} disabled={searching}>
            {searching ? "Searching..." : "Search by National ID"}
          </Button>
        </Stack>
      </form>
    </Paper>
  );
}