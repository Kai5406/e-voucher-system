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
  Divider,
  Stack,
  Typography,
} from "@mui/material";
import RestartAltIcon from "@mui/icons-material/esm/RestartAlt";
import SendIcon from "@mui/icons-material/esm/Send";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import PageHeader from "../../../components/resource/PageHeader";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import { ChannelChip, OutboxStateChip } from "../components/StatusChips";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import {
  cancelOutboxMessage,
  getOutboxMessage,
  resendOutboxMessage,
  retryOutboxMessage,
} from "../api";
import type { OutboxMessageDetail } from "../types";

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

export default function OutboxViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const [message, setMessage] = useState<OutboxMessageDetail | null>(null);
  const [busy, setBusy] = useState(false);
  const [confirmCancel, setConfirmCancel] = useState(false);

  const load = useCallback(async () => {
    setMessage(await getOutboxMessage(id));
  }, [id]);

  useEffect(() => {
    void load();
  }, [load]);

  const run = async (action: () => Promise<string>) => {
    setBusy(true);
    try {
      toast.success(await action());
      await load();
    } catch {
      toast.error("That action did not go through. Please try again.");
    } finally {
      setBusy(false);
    }
  };

  if (!message) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const variables = Object.entries(message.variables ?? {});

  return (
    <>
      <PageHeader
        title={message.template_code}
        subtitle={`Queued ${when(message.created_at)} for ${message.recipient}`}
        crumbs={[
          { label: "Outbox", to: "/notifications/outbox" },
          { label: message.template_code },
        ]}
        actions={
          <Stack direction="row" spacing={1}>
            {message.can_retry && can("notifications.resend") && (
              <Button
                variant="contained"
                size="small"
                disabled={busy}
                startIcon={<RestartAltIcon sx={{ fontSize: 16 }} />}
                onClick={() => void run(() => retryOutboxMessage(message.id))}
              >
                Retry
              </Button>
            )}
            {message.state === "SENT" && can("notifications.resend") && (
              <Button
                variant="outlined"
                size="small"
                disabled={busy}
                startIcon={<SendIcon sx={{ fontSize: 16 }} />}
                onClick={() => void run(() => resendOutboxMessage(message.id))}
              >
                Send again
              </Button>
            )}
            {message.can_cancel && can("notifications.cancel") && (
              <Button
                variant="outlined"
                size="small"
                color="error"
                disabled={busy}
                startIcon={<CancelIcon sx={{ fontSize: 16 }} />}
                onClick={() => setConfirmCancel(true)}
              >
                Cancel
              </Button>
            )}
          </Stack>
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
                  mb: 0.5,
                }}
              >
                Message
              </Typography>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 2 }}>
                Rendered from the template as it stands right now — the outbox stores the
                variables, not the prose, so a wording fix reaches messages still in the queue.
              </Typography>

              {message.rendered_error ? (
                <Alert severity="warning">{message.rendered_error}</Alert>
              ) : (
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
                  {message.rendered_body}
                </Box>
              )}
            </CardContent>
          </Card>

          {variables.length > 0 && (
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
                  Variables
                </Typography>
                <Stack divider={<Divider flexItem />} spacing={1}>
                  {variables.map(([key, value]) => (
                    <Stack
                      key={key}
                      direction="row"
                      spacing={2}
                      sx={{ pt: 1, alignItems: "flex-start" }}
                    >
                      <Typography
                        sx={{
                          fontSize: 12.5,
                          fontFamily: "monospace",
                          color: "primary.main",
                          minWidth: 150,
                          flexShrink: 0,
                        }}
                      >
                        {`{${key}}`}
                      </Typography>
                      <Typography sx={{ fontSize: 13.5, wordBreak: "break-word" }}>
                        {String(value)}
                      </Typography>
                    </Stack>
                  ))}
                </Stack>
              </CardContent>
            </Card>
          )}

          {message.error && (
            <Alert
              severity={
                message.state === "FAILED" || message.state === "STALE" ? "warning" : "error"
              }
            >
              <Typography sx={{ fontSize: 13, fontWeight: 700, mb: 0.5 }}>
                {message.state === "UNREACHABLE"
                  ? "Nobody was reachable at this address"
                  : message.state === "EXHAUSTED"
                    ? "Out of retries — this needs a human"
                    : message.state === "STALE"
                      ? "Too old to send, so it was not sent"
                      : "Last attempt failed"}
              </Typography>
              <Typography sx={{ fontSize: 13 }}>{message.error}</Typography>
              {message.state === "UNREACHABLE" && (
                <Typography sx={{ fontSize: 13, mt: 1 }}>
                  The message below was never sent. Whoever this was for still believes nothing
                  was issued to them — correct the number on their record, then re-issue.
                </Typography>
              )}
              {message.state === "STALE" && (
                <Typography sx={{ fontSize: 13, mt: 1 }}>
                  This was queued while SMS was switched off, and by the time it could have gone
                  out it was no longer true enough to send. Retrying is not offered: it would
                  deliver a message whose moment has passed. If it still matters, cause the event
                  again.
                </Typography>
              )}
            </Alert>
          )}
        </Stack>

        <Card>
          <CardContent sx={{ p: 3 }}>
            <Stack spacing={2}>
              <Field label="State">
                <Stack direction="row" spacing={1} alignItems="center">
                  <OutboxStateChip state={message.state} label={message.state_label} />
                  <ChannelChip channel={message.channel} />
                </Stack>
              </Field>
              <Field label="Recipient">
                <Typography sx={{ fontFamily: "monospace", fontSize: 13.5 }}>
                  {message.recipient}
                </Typography>
              </Field>
              <Field label="Attempts">
                <Typography>{message.attempts}</Typography>
              </Field>
              <Field label="Next attempt">
                <Typography sx={{ color: "text.secondary" }}>
                  {when(message.next_attempt_at)}
                </Typography>
              </Field>
              <Field label="Sent at">
                <Typography sx={{ color: "text.secondary" }}>{when(message.sent_at)}</Typography>
              </Field>
              <Field label="Provider message ID">
                <Typography
                  sx={{ fontFamily: "monospace", fontSize: 12.5, wordBreak: "break-all" }}
                >
                  {message.provider_message_id ?? "—"}
                </Typography>
              </Field>
              <Field label="Related to">
                <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
                  {message.correlation_type
                    ? `${message.correlation_type} · ${message.correlation_id ?? "—"}`
                    : "—"}
                </Typography>
              </Field>
            </Stack>
          </CardContent>
        </Card>
      </Box>

      <ConfirmDialog
        open={confirmCancel}
        title="Cancel this message?"
        message={`${message.template_code} to ${message.recipient} will never be sent. You can queue a fresh copy afterwards if you change your mind.`}
        confirmLabel="Cancel message"
        loading={busy}
        onClose={() => setConfirmCancel(false)}
        onConfirm={() => {
          setConfirmCancel(false);
          void run(() => cancelOutboxMessage(message.id));
        }}
      />

      <Box sx={{ mt: 3 }}>
        <Button size="small" color="inherit" onClick={() => navigate("/notifications/outbox")}>
          ← Back to outbox
        </Button>
      </Box>
    </>
  );
}
