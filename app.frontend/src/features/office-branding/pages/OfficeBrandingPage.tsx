import { useEffect, useRef, useState } from "react";
import axios from "axios";
import { Alert, Box, Button, Card, CardContent, Stack, TextField, Typography } from "@mui/material";
import UploadIcon from "@mui/icons-material/esm/Upload";
import PageHeader from "../../../components/resource/PageHeader";
import FormField from "../../../components/resource/FormField";
import BrandLogo from "../../../components/brand/BrandLogo";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import type { Office } from "../../../types/auth";
import { getOfficeBrand, removeDonorLogo, updateOfficeBrand, uploadDonorLogo, type BrandFields } from "../api";

const EMPTY: BrandFields = { programme_line: "", tagline: "", donor_name: "", primary_color: "", accent_color: "" };

/**
 * How this office looks to everyone who uses it: the name line, the donor's
 * name and logo, and the colours. It shows on every page, PDF and email.
 * Only this office changes; the other offices keep their own.
 */
export default function OfficeBrandingPage() {
  const { updateSessionUser, user } = useAuth();
  const toast = useToast();
  const [office, setOffice] = useState<Office | null>(null);
  const [fields, setFields] = useState<BrandFields>(EMPTY);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  const take = (fresh: Office) => {
    setOffice(fresh);
    setFields({
      programme_line: fresh.brand.programme_line,
      tagline: fresh.brand.tagline ?? "",
      donor_name: fresh.brand.donor_name,
      primary_color: fresh.brand.primary_color,
      accent_color: fresh.brand.accent_color,
    });
    // The top bar, sidebar and colours follow at once.
    updateSessionUser({ office: fresh });
  };

  useEffect(() => {
    getOfficeBrand()
      .then(take)
      .catch(() => toast.error("Unable to load this office's branding."));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const failed = (e: unknown, fallback: string) => {
    const data = axios.isAxiosError(e) ? (e.response?.data as { message?: string; errors?: Record<string, string[]> }) : undefined;
    if (data?.errors) {
      setErrors(Object.fromEntries(Object.entries(data.errors).map(([k, v]) => [k, v[0] ?? ""])));
    }
    toast.error(data?.message ?? fallback);
  };

  const save = async () => {
    setBusy(true);
    setErrors({});
    try {
      take(await updateOfficeBrand(fields));
      toast.success("Branding saved.");
    } catch (e) {
      failed(e, "Branding not saved.");
    } finally {
      setBusy(false);
    }
  };

  const upload = async (file: File | undefined) => {
    if (!file) return;
    setBusy(true);
    try {
      take(await uploadDonorLogo(file));
      toast.success("Logo saved.");
    } catch (e) {
      failed(e, "Logo not saved.");
    } finally {
      setBusy(false);
      if (fileInput.current) fileInput.current.value = "";
    }
  };

  const removeLogo = async () => {
    setBusy(true);
    try {
      take(await removeDonorLogo());
    } catch (e) {
      failed(e, "Logo not removed.");
    } finally {
      setBusy(false);
    }
  };

  const field = (key: keyof BrandFields, label: string, hint: string) => (
    <FormField label={label} error={errors[key]} hint={hint}>
      <TextField
        size="small"
        hiddenLabel
        fullWidth
        value={fields[key]}
        onChange={(e) => setFields((now) => ({ ...now, [key]: e.target.value }))}
        error={Boolean(errors[key])}
        inputProps={{ "aria-label": label }}
      />
    </FormField>
  );

  const preview = office?.brand;

  return (
    <Box>
      <PageHeader
        title="Office branding"
        subtitle={`How ${user?.office?.name ?? "this office"} looks on every page, PDF and email. Other offices are not changed.`}
      />

      <Stack direction={{ xs: "column", md: "row" }} spacing={2} alignItems="flex-start">
        <Card variant="outlined" sx={{ flex: 1, width: "100%" }}>
          <CardContent sx={{ p: 3 }}>
            <Stack spacing={2}>
              {field("donor_name", "Donor name", "Shown beside SAPP II, for example European Union.")}
              {field("programme_line", "Programme line", "The line at the top of PDFs and the foot of emails.")}
              {field("tagline", "Tagline", "Optional. A short line about the programme.")}
              <Stack direction="row" spacing={2}>
                <Box sx={{ flex: 1 }}>{field("primary_color", "Main colour", "Like #003399.")}</Box>
                <Box sx={{ flex: 1 }}>{field("accent_color", "Accent colour", "Like #FFCC00.")}</Box>
              </Stack>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                Clear a field and save to put the default back.
              </Typography>
              <Box>
                <Button variant="contained" onClick={() => void save()} disabled={busy || !office}>
                  Save branding
                </Button>
              </Box>
            </Stack>
          </CardContent>
        </Card>

        <Card variant="outlined" sx={{ width: { xs: "100%", md: 360 } }}>
          <CardContent sx={{ p: 3 }}>
            <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary", mb: 1.5 }}>
              Donor logo
            </Typography>
            {preview?.donor_logo_url ? (
              <Box
                component="img"
                src={preview.donor_logo_url}
                alt={preview.donor_name}
                sx={{ maxWidth: "100%", maxHeight: 120, display: "block", mb: 2, borderRadius: 1, border: 1, borderColor: "divider" }}
              />
            ) : (
              <Alert severity="info" sx={{ mb: 2 }}>
                No logo yet. A PNG or JPG, up to 1 MB.
              </Alert>
            )}
            <Stack direction="row" spacing={1}>
              <Button
                variant="outlined"
                startIcon={<UploadIcon />}
                onClick={() => fileInput.current?.click()}
                disabled={busy || !office}
              >
                {preview?.donor_logo_url ? "Replace" : "Upload"}
              </Button>
              {preview?.donor_logo_url && (
                <Button color="inherit" onClick={() => void removeLogo()} disabled={busy}>
                  Remove
                </Button>
              )}
            </Stack>
            <input
              ref={fileInput}
              type="file"
              accept="image/png,image/jpeg"
              hidden
              data-testid="donor-logo-input"
              onChange={(e) => void upload(e.target.files?.[0])}
            />

            {preview && (
              <Box sx={{ mt: 3 }}>
                <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary", mb: 1 }}>
                  PDF header
                </Typography>
                <Box sx={{ bgcolor: preview.primary_color, color: "#fff", borderRadius: 1, p: 1.5, display: "flex", alignItems: "center", gap: 1 }}>
                  <BrandLogo size={28} />
                  <Box sx={{ flex: 1, minWidth: 0 }}>
                    <Typography sx={{ fontSize: 9.5, fontWeight: 700, letterSpacing: 1, textTransform: "uppercase" }}>
                      {preview.programme_line}
                    </Typography>
                    <Typography sx={{ fontSize: 13, fontWeight: 800 }}>{preview.donor_name} e-Voucher Programme</Typography>
                  </Box>
                  {preview.donor_logo_url && (
                    <Box component="img" src={preview.donor_logo_url} alt="" sx={{ height: 26, bgcolor: "#fff", p: 0.25, borderRadius: 0.5 }} />
                  )}
                </Box>
              </Box>
            )}
          </CardContent>
        </Card>
      </Stack>
    </Box>
  );
}
