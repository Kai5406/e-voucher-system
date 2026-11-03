import type { ReactNode } from "react";
import { useCallback, useEffect, useState } from "react";
import { useParams } from "react-router-dom";
import { Box, Button, Card, CardContent, Chip, CircularProgress, Divider, Stack, Typography } from "@mui/material";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import PasswordIcon from "@mui/icons-material/esm/Password";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import PageHeader from "../../../components/resource/PageHeader";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import { cancelVoucher, getVoucher, resetVoucherPin } from "../api";
import type { VoucherPackageType, VoucherRecord, VoucherStatus } from "../types";
import { PACKAGE_TYPE_LABELS } from "../../packages/types";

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

const STATUS_LABEL: Record<VoucherStatus, string> = { ISSUED: "Issued", PARTIALLY_REDEEMED: "Partially redeemed", REDEEMED: "Redeemed", CANCELLED: "Cancelled", EXPIRED: "Expired" };
const STATUS_COLOR: Record<VoucherStatus, "default" | "primary" | "success" | "warning" | "error"> = {
  ISSUED: "primary", PARTIALLY_REDEEMED: "warning", REDEEMED: "success", CANCELLED: "default", EXPIRED: "warning",
};
const TYPE_LABEL: Record<VoucherPackageType, string> = PACKAGE_TYPE_LABELS;

export default function VoucherViewPage() {
  const { id = "" } = useParams();
  const [voucher, setVoucher] = useState<VoucherRecord | null>(null);
  const [confirmCancel, setConfirmCancel] = useState(false);
  const [busy, setBusy] = useState(false);
  const [confirmPin, setConfirmPin] = useState(false);
  const { can } = useAuth();
  const toast = useToast();

  const load = useCallback(async () => {
    setVoucher(await getVoucher(id));
  }, [id]);

  useEffect(() => { void load(); }, [load]);

  const onCancel = async () => {
    setBusy(true);
    try { await cancelVoucher(id); setConfirmCancel(false); await load(); } finally { setBusy(false); }
  };

  const onResetPin = async () => {
    setBusy(true);
    try {
      toast.success(await resetVoucherPin(id));
      setConfirmPin(false);
    } catch {
      toast.error("The new PIN was not sent.");
    } finally {
      setBusy(false);
    }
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
          <Stack direction="row" spacing={1}>
            {can("vouchers.reset_pin") && (voucher.status === "ISSUED" || voucher.status === "PARTIALLY_REDEEMED") && (
              <Button variant="outlined" size="small" startIcon={<PasswordIcon sx={{ fontSize: 16 }} />} onClick={() => setConfirmPin(true)}>
                Send new PIN
              </Button>
            )}
            {voucher.status === "ISSUED" && (
              <Button variant="outlined" color="error" size="small" startIcon={<CancelIcon sx={{ fontSize: 16 }} />} onClick={() => setConfirmCancel(true)}>
                Cancel voucher
              </Button>
            )}
          </Stack>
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
            {(voucher.redemptions?.length ?? 0) > 0 && (
              <>
                <Divider />
                <Box>
                  <SectionTitle>Inputs collected</SectionTitle>
                  {/* One card per input: each hand-over is its own transaction. */}
                  <Stack spacing={1.5}>
                    {voucher.redemptions!.map((row) => (
                      <Box key={row.id} sx={{ p: 1.5, borderRadius: 1.5, border: 1, borderColor: "divider" }}>
                        <Typography sx={{ fontSize: 13, fontWeight: 600 }}>
                          {row.input_name} {row.quantity}
                          {row.unit}
                        </Typography>
                        <Typography sx={{ fontSize: 13, mt: 0.25 }}>
                          {row.redeemed_at ? new Date(row.redeemed_at).toLocaleString() : "—"}
                          {row.dealer ? ` · ${row.dealer.shop_name}` : ""}
                        </Typography>
                        <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.25 }}>
                          {row.completes_voucher ? "Last input — voucher complete" : "Collected"}
                          {row.collected_by === "GROUP_LEADER"
                            ? ` · by ${row.collector?.full_name ?? "a group leader"}${
                                row.collector?.office_role
                                  ? ` (${row.collector.office_role.charAt(0)}${row.collector.office_role.slice(1).toLowerCase()})`
                                  : ""
                              }`
                            : " · by the farmer"}
                        </Typography>
                      </Box>
                    ))}
                  </Stack>
                </Box>
              </>
            )}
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
      <ConfirmDialog
        open={confirmPin}
        title="Send a new PIN"
        message="A new 6-digit PIN goes by SMS to the phone on file. The old PIN stops working at once, and any lock from wrong tries is cleared."
        confirmLabel="Send new PIN"
        loading={busy}
        onConfirm={onResetPin}
        onClose={() => setConfirmPin(false)}
      />
    </>
  );
}
