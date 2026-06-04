import type { ReactNode } from "react";
import { useCallback, useEffect, useState } from "react";
import { useParams } from "react-router-dom";
import { Box, Button, Card, CardContent, Chip, CircularProgress, Divider, Stack, Typography } from "@mui/material";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import PageHeader from "../../../components/resource/PageHeader";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import { cancelVoucher, getVoucher } from "../api";
import type { VoucherPackageType, VoucherRecord, VoucherStatus } from "../types";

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

const STATUS_LABEL: Record<VoucherStatus, string> = { ISSUED: "Issued", REDEEMED: "Redeemed", CANCELLED: "Cancelled", EXPIRED: "Expired" };
const STATUS_COLOR: Record<VoucherStatus, "default" | "primary" | "success" | "warning" | "error"> = {
  ISSUED: "primary", REDEEMED: "success", CANCELLED: "default", EXPIRED: "warning",
};
const TYPE_LABEL: Record<VoucherPackageType, string> = { FERTILIZER: "Fertilizer", SEEDS: "Seeds", COMBO: "Combo" };

export default function VoucherViewPage() {
  const { id = "" } = useParams();
  const [voucher, setVoucher] = useState<VoucherRecord | null>(null);
  const [confirmCancel, setConfirmCancel] = useState(false);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setVoucher(await getVoucher(id));
  }, [id]);

  useEffect(() => { void load(); }, [load]);

  const onCancel = async () => {
    setBusy(true);
    try { await cancelVoucher(id); setConfirmCancel(false); await load(); } finally { setBusy(false); }
  };

  if (!voucher) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  return (
    <>
      <PageHeader
        title={voucher.voucher_code}
        crumbs={[{ label: "Vouchers", to: "/vouchers" }, { label: voucher.voucher_code }]}
        actions={
          voucher.status === "ISSUED" ? (
            <Button variant="outlined" color="error" size="small" startIcon={<CancelIcon sx={{ fontSize: 16 }} />} onClick={() => setConfirmCancel(true)}>
              Cancel voucher
            </Button>
          ) : undefined
        }
      />
      <Card sx={{ maxWidth: 640 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={3}>
            <Box>
              <SectionTitle>Voucher</SectionTitle>
              <Stack spacing={2}>
                <Field label="Code"><Typography sx={{ fontFamily: "monospace" }}>{voucher.voucher_code}</Typography></Field>
                <Field label="Status">
                  <Chip size="small" color={STATUS_COLOR[voucher.status]} label={STATUS_LABEL[voucher.status]} sx={{ fontSize: 11, height: 22 }} />
                </Field>
                <Field label="Type">
                  <Chip size="small" variant="outlined" label={TYPE_LABEL[voucher.package_type]} sx={{ fontSize: 11, height: 22 }} />
                </Field>
                <Field label="Issued"><Typography>{voucher.issued_at ? new Date(voucher.issued_at).toLocaleString() : "—"}</Typography></Field>
                <Field label="Redeemed"><Typography>{voucher.redeemed_at ? new Date(voucher.redeemed_at).toLocaleString() : "—"}</Typography></Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Beneficiary</SectionTitle>
              <Stack spacing={2}>
                <Field label="Farmer"><Typography>{voucher.farmer?.full_name ?? "—"}</Typography></Field>
                <Field label="Farmer code"><Typography sx={{ fontFamily: "monospace" }}>{voucher.farmer?.farmer_code ?? "—"}</Typography></Field>
                <Field label="Group">
                  <Typography>{voucher.group?.name ?? "—"} <Box component="span" sx={{ color: "text.secondary", fontFamily: "monospace", fontSize: 12 }}>{voucher.group?.group_code ?? ""}</Box></Typography>
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Package</SectionTitle>
              <Stack spacing={2}>
                <Field label="Name"><Typography>{voucher.package?.name ?? "—"}</Typography></Field>
                <Field label="Season"><Typography>{voucher.season?.name ?? "—"}</Typography></Field>
              </Stack>
            </Box>
          </Stack>
        </CardContent>
      </Card>
      <ConfirmDialog
        open={confirmCancel}
        title="Cancel voucher"
        message={`Cancel voucher ${voucher.voucher_code}? The farmer will be allowed to receive this package again.`}
        confirmLabel="Cancel voucher"
        loading={busy}
        onConfirm={onCancel}
        onClose={() => setConfirmCancel(false)}
      />
    </>
  );
}
