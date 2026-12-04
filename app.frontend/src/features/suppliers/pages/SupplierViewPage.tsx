import { useEffect, useState } from "react";
import { Link as RouterLink, useNavigate, useParams } from "react-router-dom";
import { Box, Button, Card, CardContent, Chip, CircularProgress, Divider, Link, Stack, Typography } from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { getSupplier } from "../api";
import type { SupplierRecord } from "../types";

export default function SupplierViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const [supplier, setSupplier] = useState<SupplierRecord | null>(null);

  useEffect(() => {
    void getSupplier(id).then(setSupplier);
  }, [id]);

  if (!supplier) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const points = supplier.selling_points ?? [];

  return (
    <>
      <PageHeader
        title={supplier.name}
        crumbs={[{ label: "Agro-dealers", to: "/suppliers" }, { label: supplier.code }]}
        actions={
          can("dealers.update") ? (
            <Button variant="contained" startIcon={<EditIcon />} onClick={() => navigate(`/suppliers/${id}/edit`)}>
              Edit
            </Button>
          ) : null
        }
      />
      <Card sx={{ maxWidth: 720 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={2}>
            <Stack direction="row" spacing={1} alignItems="center">
              <Chip size="small" label={supplier.code} sx={{ fontWeight: 700 }} />
              <Chip
                size="small"
                color={supplier.is_active ? "success" : "default"}
                label={supplier.is_active ? "Active" : "Inactive"}
              />
            </Stack>
            <Divider />
            <Typography sx={{ fontSize: 12, textTransform: "uppercase", letterSpacing: 0.6, color: "text.secondary", fontWeight: 700 }}>
              Selling points ({points.length})
            </Typography>
            {points.length === 0 ? (
              <Typography color="text.secondary">No selling points yet. Edit to add them.</Typography>
            ) : (
              points.map((p) => (
                <Box key={p.id}>
                  <Link component={RouterLink} to={`/agro-dealers/${p.id}`} sx={{ fontWeight: 600 }}>
                    {p.shop_name}
                  </Link>
                  <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                    {p.shop_code} · {p.user?.name ?? "No user linked"}
                  </Typography>
                </Box>
              ))
            )}
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}
