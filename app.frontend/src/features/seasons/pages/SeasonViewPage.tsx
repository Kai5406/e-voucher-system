import type { ReactNode } from "react";
import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, Button, Card, CardContent, Chip, CircularProgress, Stack, Typography } from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import PageHeader from "../../../components/resource/PageHeader";
import { getSeason } from "../api";
import type { SeasonRecord } from "../types";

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

export default function SeasonViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [season, setSeason] = useState<SeasonRecord | null>(null);

  useEffect(() => { void getSeason(id).then(setSeason); }, [id]);

  if (!season) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  return (
    <>
      <PageHeader
        title={season.name}
        crumbs={[{ label: "Seasons", to: "/seasons" }, { label: season.name }]}
        actions={
          <Button variant="contained" size="small" startIcon={<EditIcon sx={{ fontSize: 16 }} />} onClick={() => navigate(`/seasons/${id}/edit`)}>
            Edit
          </Button>
        }
      />
      <Card sx={{ maxWidth: 560 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={2}>
            <Field label="Name"><Typography>{season.name}</Typography></Field>
            <Field label="Year"><Typography>{season.year}</Typography></Field>
            <Field label="Status">
              <Chip size="small" color={season.is_active ? "success" : "default"} label={season.is_active ? "Active" : "Inactive"} sx={{ fontSize: 11, height: 22 }} />
            </Field>
            <Field label="Period">
              <Typography sx={{ color: "text.secondary" }}>
                {season.starts_at ?? "—"} → {season.ends_at ?? "—"}
              </Typography>
            </Field>
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}
