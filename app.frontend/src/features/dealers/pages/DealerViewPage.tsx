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
import { getDealer } from "../api";
import type { AccreditationStatus, AgroDealerRecord } from "../types";

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <Box>
      <Typography sx={{ fontSize: 11, textTransform: "uppercase", letterSpacing: 0.6, color: "text.secondary", fontWeight: 700, mb: 0.5 }}>
        {label}
      </Typography>
      <Box sx={{ fontSize: 14 }}>{children}</Box>
    </Box>
  );
}

function SectionTitle({ children }: { children: ReactNode }) {
  return (
    <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary", mb: 1.5 }}>
      {children}
    </Typography>
  );
}

const ACC_LABEL: Record<AccreditationStatus, string> = { PENDING: "Pending", ACCREDITED: "Accredited", REVOKED: "Revoked" };
const ACC_COLOR: Record<AccreditationStatus, "default" | "warning" | "success" | "error"> = {
  PENDING: "warning", ACCREDITED: "success", REVOKED: "error",
};

export default function DealerViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [dealer, setDealer] = useState<AgroDealerRecord | null>(null);

  useEffect(() => { void getDealer(id).then(setDealer); }, [id]);

  if (!dealer) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  return (
    <>
      <PageHeader
        title={dealer.shop_name}
        crumbs={[{ label: "Selling points", to: "/agro-dealers" }, { label: dealer.shop_name }]}
        actions={
          <Button variant="contained" size="small" startIcon={<EditIcon sx={{ fontSize: 16 }} />} onClick={() => navigate(`/agro-dealers/${id}/edit`)}>
            Edit
          </Button>
        }
      />
      <Card sx={{ maxWidth: 640 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={3}>
            <Box>
              <SectionTitle>Selling point</SectionTitle>
              <Stack spacing={2}>
                <Field label="Name"><Typography>{dealer.shop_name}</Typography></Field>
                <Field label="Agro-dealer">
                  <Typography color={(dealer.suppliers ?? []).length ? "text.primary" : "text.disabled"}>
                    {(dealer.suppliers ?? []).map((s) => s.name).join(", ") || "Not linked to an agro-dealer"}
                  </Typography>
                </Field>
                <Field label="Code"><Typography sx={{ fontFamily: "monospace" }}>{dealer.shop_code}</Typography></Field>
                <Field label="Owner"><Typography>{dealer.owner_name}</Typography></Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Location</SectionTitle>
              <Stack spacing={2}>
                <Field label="District">
                  {dealer.district ? (
                    <Box>
                      <Typography>{dealer.district.name}</Typography>
                      <Typography
                        sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace", mt: 0.25 }}
                      >
                        {dealer.district.code} · vote {dealer.district.vote_code}
                        {dealer.district.region ? ` · ${dealer.district.region.name} Region` : ""}
                      </Typography>
                    </Box>
                  ) : (
                    <Typography sx={{ color: "text.disabled" }}>—</Typography>
                  )}
                </Field>
                <Field label="EPA"><Typography>{dealer.epa?.name ?? "—"}</Typography></Field>
                <Field label="GPS">
                  {dealer.gps_lat != null && dealer.gps_lng != null ? (
                    <Box>
                      <Typography sx={{ fontFamily: "monospace" }}>
                        {dealer.gps_lat.toFixed(5)}, {dealer.gps_lng.toFixed(5)}
                      </Typography>
                      <Typography sx={{ fontSize: 11.5, mt: 0.25 }}>
                        <a
                          href={`https://www.openstreetmap.org/?mlat=${dealer.gps_lat}&mlon=${dealer.gps_lng}#map=16/${dealer.gps_lat}/${dealer.gps_lng}`}
                          target="_blank"
                          rel="noreferrer"
                        >
                          Open on a map
                        </a>
                      </Typography>
                    </Box>
                  ) : (
                    <Typography sx={{ color: "text.disabled" }}>Not recorded</Typography>
                  )}
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Device & accreditation</SectionTitle>
              <Stack spacing={2}>
                <Field label="Device">
                  <Chip size="small" variant="outlined" label={dealer.device_type === "USSD" ? "USSD" : "Smartphone / Web"} sx={{ fontSize: 11, height: 22 }} />
                </Field>
                <Field label="Status">
                  <Chip size="small" color={ACC_COLOR[dealer.accreditation_status]} label={ACC_LABEL[dealer.accreditation_status]} sx={{ fontSize: 11, height: 22 }} />
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Linked user</SectionTitle>
              {dealer.user ? (
                <Stack spacing={2}>
                  <Field label="Name"><Typography>{dealer.user.name}</Typography></Field>
                  <Field label="Email"><Typography>{dealer.user.email}</Typography></Field>
                </Stack>
              ) : (
                <Typography sx={{ color: "text.disabled", fontSize: 13 }}>No user linked.</Typography>
              )}
            </Box>
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}
