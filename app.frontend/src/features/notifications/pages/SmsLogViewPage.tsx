import { useCallback, useEffect, useState } from "react";
import type { ReactNode } from "react";
import { useNavigate, useParams } from "react-router-dom";
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  CircularProgress,
  Stack,
  Typography,
} from "@mui/material";
import SendIcon from "@mui/icons-material/esm/Send";
import PageHeader from "../../../components/resource/PageHeader";
import { DeliveryStatusChip } from "../components/StatusChips";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { getSmsLog, resendSmsLog } from "../api";
import type { SmsLogRecord } from "../types";

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <Box>
      <Typography
        sx={{
          fontSize: 11,
          textTransform: "uppercase",
          letterSpacing: 0.6,
          color: "text.secondary",
          fontWeight: 700,
          mb: 0.5,
        }}
      >
        {label}
      </Typography>
      <Box sx={{ fontSize: 14 }}>{children}</Box>
    </Box>
  );
}

function when(value: string | null): string {
  return value ? new Date(value).toLocaleString() : "—";
}

export default function SmsLogViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const [log, setLog] = useState<SmsLogRecord | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setLog(await getSmsLog(id));
  }, [id]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!log) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const failed = ["UNDELIVERED", "FAILED", "REJECTED", "EXPIRED"].includes(
    log.delivery_status ?? "",
  );

  const resend = async () => {
    setBusy(true);
    try {
      toast.success(await resendSmsLog(log.id));
      await load();
    } catch {
      toast.error("Unable to queue a resend for this message.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader
        title={log.recipient}
        subtitle={`Sent ${when(log.created_at)} via ${log.gateway}`}
        crumbs={[{ label: "SMS log", to: "/notifications/sms-log" }, { label: log.recipient }]}
        actions={
          failed && can("notifications.resend") ? (
            <Button
              variant="contained"
              size="small"
              disabled={busy}
              startIcon={<SendIcon sx={{ fontSize: 16 }} />}
              onClick={() => void resend()}
            >
              Resend
            </Button>
          ) : undefined
        }
      />

      <Box
        sx={{
          display: "grid",
          gridTemplateColumns: { xs: "1fr", lg: "minmax(0, 1fr) 340px" },
          gap: { xs: 2, lg: 3 },
          alignItems: "start",
        }}
      >
        <Stack spacing={2}>
          <Card>
            <CardContent sx={{ p: 3 }}>
              <Typography
                sx={{
                  fontFamily: '"Albert Sans", sans-serif',
                  fontSize: 15.5,
                  fontWeight: 700,
                  mb: 1.5,
                }}
              >
                Message as sent
              </Typography>
              <Box
                sx={{
                  p: 2,
                  borderRadius: 2,
                  bgcolor: "rgba(0,110,182,0.04)",
                  border: 1,
                  borderColor: "divider",
                  fontSize: 14,
                  lineHeight: 1.6,
                  whiteSpace: "pre-wrap",
                }}
              >
                {log.message}
              </Box>
              <Typography sx={{ mt: 1, fontSize: 11.5, color: "text.disabled" }}>
                {log.message.length} characters
              </Typography>
            </CardContent>
          </Card>

          {log.failure_reason && (
            <Alert severity="error">
              <Typography sx={{ fontSize: 13, fontWeight: 700, mb: 0.5 }}>
                Carrier reported a failure
              </Typography>
              <Typography sx={{ fontSize: 13 }}>{log.failure_reason}</Typography>
            </Alert>
          )}
        </Stack>

        <Card>
          <CardContent sx={{ p: 3 }}>
            <Stack spacing={2}>
              <Field label="Delivery">
                <DeliveryStatusChip
                  status={log.delivery_status}
                  label={log.delivery_status_label}
                />
              </Field>
              <Field label="Delivered at">
                <Typography sx={{ color: "text.secondary" }}>{when(log.delivered_at)}</Typography>
              </Field>
              <Field label="Trigger">
                <Typography>{log.template_code ?? "—"}</Typography>
              </Field>
              <Field label="Gateway">
                <Typography>{log.gateway}</Typography>
              </Field>
              <Field label="Provider status">
                {/* The carrier's own wording — this is what support will ask
                    for when a message has to be traced on their side. */}
                <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
                  {log.provider_status ?? "—"}
                  {log.status_code !== null ? ` (${log.status_code})` : ""}
                </Typography>
              </Field>
              <Field label="Provider message ID">
                <Typography
                  sx={{ fontFamily: "monospace", fontSize: 12.5, wordBreak: "break-all" }}
                >
                  {log.message_id ?? "—"}
                </Typography>
              </Field>
              <Field label="Cost">
                <Typography>{log.cost ?? "—"}</Typography>
              </Field>
              {log.farmer && (
                <Field label="Beneficiary">
                  <Typography sx={{ fontSize: 13.5 }}>{log.farmer.full_name}</Typography>
                  <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                    {log.farmer.farmer_code}
                  </Typography>
                </Field>
              )}
              {log.voucher && (
                <Field label="Voucher">
                  <Button
                    size="small"
                    sx={{ p: 0, minWidth: 0, fontFamily: "monospace", fontSize: 13 }}
                    onClick={() => navigate(`/vouchers/${log.voucher?.id}`)}
                  >
                    {log.voucher.voucher_code}
                  </Button>
                </Field>
              )}
            </Stack>
          </CardContent>
        </Card>
      </Box>

      <Box sx={{ mt: 3 }}>
        <Button size="small" color="inherit" onClick={() => navigate("/notifications/sms-log")}>
          ← Back to SMS log
        </Button>
      </Box>
    </>
  );
}
