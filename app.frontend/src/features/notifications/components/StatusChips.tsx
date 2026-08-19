import { Chip, Tooltip } from "@mui/material";
import EmailIcon from "@mui/icons-material/esm/MailOutline";
import SmsIcon from "@mui/icons-material/esm/SmsOutlined";
import type { MessageChannel, OutboxState, SmsDeliveryState } from "../types";

type Tone = "default" | "success" | "warning" | "error" | "info";

const CHIP_SX = { fontSize: 11, height: 22, fontWeight: 700 } as const;

/**
 * Outbox lifecycle colours.
 *
 * SENT is deliberately "info", not "success": the gateway accepted the message,
 * which is not the same as a handset receiving it. Only the delivery log can
 * say that, and colouring it green here would tell an operator the job is done
 * when it may not be.
 */
const OUTBOX_TONE: Record<OutboxState, Tone> = {
  PENDING: "default",
  SENDING: "info",
  SENT: "info",
  FAILED: "warning",
  EXHAUSTED: "error",
  CANCELLED: "default",
  UNREACHABLE: "error",
};

const OUTBOX_HINT: Record<OutboxState, string> = {
  PENDING: "Waiting for the processor to pick it up.",
  SENDING: "Claimed by a worker right now.",
  SENT: "The gateway accepted it. Delivery is confirmed in the SMS log, not here.",
  FAILED: "The last attempt failed. It will retry automatically.",
  EXHAUSTED: "Out of retries. Nothing further happens without a human.",
  CANCELLED: "Withdrawn before it went out.",
  UNREACHABLE:
    "There was no usable phone number or email on the recipient's record. Retrying will not help — correct the record first.",
};

export function OutboxStateChip({ state, label }: { state: OutboxState; label?: string }) {
  return (
    <Tooltip title={OUTBOX_HINT[state]} placement="top">
      <Chip size="small" color={OUTBOX_TONE[state]} label={label ?? state} sx={CHIP_SX} />
    </Tooltip>
  );
}

/** Carrier-reported delivery outcome. */
const DELIVERY_TONE: Record<SmsDeliveryState, Tone> = {
  PENDING: "default",
  SENT: "info",
  DELIVERED: "success",
  UNDELIVERED: "warning",
  FAILED: "error",
  REJECTED: "error",
  EXPIRED: "warning",
};

export function DeliveryStatusChip({
  status,
  label,
}: {
  status: SmsDeliveryState | null;
  label?: string | null;
}) {
  if (!status) {
    return <Chip size="small" variant="outlined" label="Unknown" sx={CHIP_SX} />;
  }
  return <Chip size="small" color={DELIVERY_TONE[status]} label={label ?? status} sx={CHIP_SX} />;
}

export function ChannelChip({ channel }: { channel: MessageChannel | null }) {
  if (!channel) return null;
  const isSms = channel === "SMS";
  return (
    <Chip
      size="small"
      variant="outlined"
      icon={isSms ? <SmsIcon sx={{ fontSize: 13 }} /> : <EmailIcon sx={{ fontSize: 13 }} />}
      label={isSms ? "SMS" : "Email"}
      sx={{ ...CHIP_SX, fontWeight: 600, "& .MuiChip-icon": { ml: 0.75 } }}
    />
  );
}
