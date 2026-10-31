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
  // Not an error. The system declined to send something whose moment had
  // passed, which is the correct decision - colouring it red would send
  // somebody looking for a fault that is not there.
  STALE: "warning",
};

const OUTBOX_HINT: Record<OutboxState, string> = {
  PENDING: "Queued for processing.",
  SENDING: "Currently being processed.",
  SENT: "Accepted by the gateway. Delivery confirmation is recorded in the SMS delivery log.",
  FAILED: "The last attempt failed. The system will retry automatically.",
  EXHAUSTED: "All retry attempts used. Manual action is required.",
  CANCELLED: "Cancelled before sending.",
  UNREACHABLE:
    "The recipient's record has no valid phone number or email address. Correct the record before retrying.",
  STALE:
    "Queued beyond the permitted age and withdrawn without sending. A large number of these indicates the gateway was disabled for a period. Retrying is not offered because the message is no longer current; trigger the originating event again if notification is still required.",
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
