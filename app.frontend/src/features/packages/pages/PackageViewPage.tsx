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
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableRow,
  Typography,
} from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import PageHeader from "../../../components/resource/PageHeader";
import { getPackage } from "../api";
import type { PackageRecord } from "../types";
import { PACKAGE_TYPE_LABELS, PACKAGE_TYPE_TONES, describeCovers } from "../types";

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

const TYPE_LABEL = PACKAGE_TYPE_LABELS;
const TYPE_COLOR = PACKAGE_TYPE_TONES;

export default function PackageViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [pkg, setPkg] = useState<PackageRecord | null>(null);

  useEffect(() => { void getPackage(id).then(setPkg); }, [id]);

  if (!pkg) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  return (
    <>
      <PageHeader
        title={pkg.name}
        crumbs={[{ label: "Packages", to: "/packages" }, { label: pkg.name }]}
        actions={
          <Button variant="contained" size="small" startIcon={<EditIcon sx={{ fontSize: 16 }} />} onClick={() => navigate(`/packages/${id}/edit`)}>
            Edit
          </Button>
        }
      />
      <Card sx={{ maxWidth: 720 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={3}>
            <Box>
              <SectionTitle>Package details</SectionTitle>
              <Stack spacing={2}>
                <Field label="Name"><Typography>{pkg.name}</Typography></Field>
                <Field label="Season"><Typography>{pkg.season?.name ?? "—"}</Typography></Field>
                <Field label="Type">
                  <Chip
                    size="small"
                    color={TYPE_COLOR[pkg.type]}
                    label={
                      pkg.type === "COMBO" && pkg.covers?.length
                        ? `Combo · ${describeCovers(pkg.covers)}`
                        : TYPE_LABEL[pkg.type]
                    }
                    sx={{ fontSize: 11, height: 22 }}
                  />
                </Field>
                <Field label="Status">
                  <Chip size="small" color={pkg.is_active ? "success" : "default"} label={pkg.is_active ? "Active" : "Hidden"} sx={{ fontSize: 11, height: 22 }} />
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Inputs</SectionTitle>
              <Table size="small" sx={{ "& th": { fontSize: 11, fontWeight: 700, letterSpacing: 0.4, textTransform: "uppercase", color: "text.secondary" }, "& td": { fontSize: 13 } }}>
                <TableHead>
                  <TableRow>
                    <TableCell>Input</TableCell>
                    <TableCell>Unit</TableCell>
                    <TableCell align="right">Quantity</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {(pkg.items ?? []).map((item) => (
                    <TableRow key={item.id ?? `${item.input_name}-${item.order}`}>
                      <TableCell>{item.input_name}</TableCell>
                      <TableCell>{item.unit}</TableCell>
                      <TableCell align="right" sx={{ fontVariantNumeric: "tabular-nums" }}>{item.quantity}</TableCell>
                    </TableRow>
                  ))}
                  {(pkg.items?.length ?? 0) === 0 && (
                    <TableRow>
                      <TableCell colSpan={3} align="center" sx={{ color: "text.disabled" }}>No items.</TableCell>
                    </TableRow>
                  )}
                </TableBody>
              </Table>
            </Box>
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}
