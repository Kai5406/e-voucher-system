import { Box, Button, Chip, Divider, Stack, Typography } from "@mui/material";
import CheckIcon from "@mui/icons-material/esm/Check";
import RefreshIcon from "@mui/icons-material/esm/Refresh";
import PrintIcon from "@mui/icons-material/esm/Print";
import type { LookupResult } from "../types";
import type { HandOverResult } from "../../types";
import { PACKAGE_TYPE_LABELS } from "../../../packages/types";

const TYPE_LABEL: Record<string, string> = PACKAGE_TYPE_LABELS;

interface DoneScreenProps {
  result: LookupResult;
  redeemedAt: string;
  dealerName?: string;
  /** Human who confirmed the redemption (signatory on the receipt). */
  confirmedBy?: { name: string; email?: string } | null;
  /** What was just handed over — one transaction per input — and by whom. */
  handOver?: HandOverResult | null;
  onNext: () => void;
}

const OFFICE_LABEL: Record<string, string> = {
  CHAIRPERSON: "Chairperson",
  SECRETARY: "Secretary",
  TREASURER: "Treasurer",
};

function formatLong(iso: string): string {
  return new Date(iso).toLocaleString(undefined, {
    weekday: "short",
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export default function DoneScreen({
  result,
  redeemedAt,
  dealerName,
  confirmedBy,
  handOver,
  onNext,
}: DoneScreenProps) {
  const { voucher, farmer, package: pkg, season } = result;

  // A hand-over that did not complete the voucher is the case the slip has to
  // be clearest about: what went out the door now, and what the farmer is
  // still owed and will come back for. The server says both.
  const complete = handOver ? handOver.completes_voucher : true;
  const handedOver = handOver?.redemptions ?? [];
  const stillOwed = handOver?.remaining ?? [];
  const collector =
    handOver?.collected_by === "GROUP_LEADER" && handOver.collector
      ? `${handOver.collector.full_name}${
          handOver.collector.office_role ? ` (${OFFICE_LABEL[handOver.collector.office_role] ?? handOver.collector.office_role})` : ""
        }`
      : null;

  return (
    <Stack spacing={2.5} alignItems="center">
      {/* Big success card */}
      <Box
        sx={{
          width: "100%",
          maxWidth: 640,
          borderRadius: 3,
          overflow: "hidden",
          border: 1,
          borderColor: "rgba(0,110,182,0.25)",
          background: "linear-gradient(160deg, #f1f7f1 0%, #ffffff 60%)",
          textAlign: "center",
          px: { xs: 3, md: 4 },
          py: { xs: 4, md: 5 },
          position: "relative",
        }}
      >
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            inset: 0,
            background:
              "radial-gradient(circle at 50% 20%, rgba(0,110,182,0.10) 0%, transparent 60%)",
            pointerEvents: "none",
          }}
        />
        <Stack alignItems="center" spacing={2} sx={{ position: "relative" }}>
          <Box
            sx={{
              width: 72,
              height: 72,
              borderRadius: "50%",
              background: "linear-gradient(135deg, #006eb6 0%, #004f88 100%)",
              display: "grid",
              placeItems: "center",
              color: "#fff",
              boxShadow: "0 14px 32px rgba(0,110,182,0.35)",
            }}
          >
            <CheckIcon sx={{ fontSize: 40 }} />
          </Box>
          <Typography
            sx={{
              fontFamily: '"Albert Sans", sans-serif',
              fontSize: { xs: 22, md: 26 },
              fontWeight: 800,
              color: "primary.dark",
              lineHeight: 1.2,
            }}
          >
            {complete ? "Redemption complete" : "Inputs handed over"}
          </Typography>
          <Typography sx={{ fontSize: 13.5, color: "text.secondary", maxWidth: 420 }}>
            Hand the inputs over to{" "}
            <Box component="span" sx={{ fontWeight: 700, color: "text.primary" }}>
              {collector ?? farmer?.full_name ?? "the farmer"}
            </Box>{" "}
            and confirm receipt.{" "}
            {complete
              ? "The voucher is now marked as redeemed."
              : "The voucher remains open for the outstanding inputs."}
          </Typography>
        </Stack>
      </Box>

      {/* Receipt card */}
      <Box
        sx={{
          width: "100%",
          maxWidth: 640,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          overflow: "hidden",
        }}
      >
        <Stack
          direction="row"
          alignItems="center"
          justifyContent="space-between"
          sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider" }}
        >
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.secondary",
            }}
          >
            Receipt
          </Typography>
          <Typography sx={{ fontFamily: "monospace", fontSize: 12, color: "text.disabled" }}>
            {voucher.code}
          </Typography>
        </Stack>

        <Stack spacing={1.5} sx={{ p: 2.5 }}>
          <ReceiptRow label="Farmer" value={farmer?.full_name ?? "—"} />
          {farmer?.farmer_code && (
            <ReceiptRow label="Farmer code" value={farmer.farmer_code} mono />
          )}
          <Divider sx={{ my: 0.5 }} />
          <ReceiptRow label="Package" value={pkg?.name ?? "—"} />
          {pkg && (
            <ReceiptRow
              label="Type"
              value={
                <Chip
                  size="small"
                  label={TYPE_LABEL[pkg.type] ?? pkg.type}
                  sx={{ fontSize: 11, height: 22, fontWeight: 600 }}
                />
              }
            />
          )}
          {pkg && pkg.items.length > 0 && (
            <Box sx={{ mt: 1 }}>
              <Typography
                sx={{
                  fontSize: 10.5,
                  fontWeight: 700,
                  letterSpacing: 0.5,
                  textTransform: "uppercase",
                  color: "text.disabled",
                  mb: 0.75,
                }}
              >
                {handOver ? "Issued in this transaction" : "Items"}
              </Typography>
              <Stack spacing={0.5}>
                {(handOver ? handedOver : pkg.items).map((item, i) => (
                  <Stack
                    key={i}
                    direction="row"
                    justifyContent="space-between"
                    sx={{ fontSize: 13, color: "text.primary" }}
                  >
                    <Box component="span">{item.input_name}</Box>
                    <Box
                      component="span"
                      sx={{ fontWeight: 700, fontVariantNumeric: "tabular-nums" }}
                    >
                      {item.quantity} {item.unit}
                    </Box>
                  </Stack>
                ))}
              </Stack>
              {stillOwed.length > 0 && (
                <Box sx={{ mt: 1.5 }}>
                  <Typography
                    sx={{
                      fontSize: 10.5,
                      fontWeight: 700,
                      letterSpacing: 0.5,
                      textTransform: "uppercase",
                      color: "warning.dark",
                      mb: 0.75,
                    }}
                  >
                    Outstanding
                  </Typography>
                  <Stack spacing={0.5}>
                    {stillOwed.map((item) => (
                      <Stack
                        key={item.package_item_id}
                        direction="row"
                        justifyContent="space-between"
                        sx={{ fontSize: 13, color: "text.secondary" }}
                      >
                        <Box component="span">{item.input_name}</Box>
                        <Box component="span" sx={{ fontWeight: 700, fontVariantNumeric: "tabular-nums" }}>
                          {item.quantity} {item.unit}
                        </Box>
                      </Stack>
                    ))}
                  </Stack>
                </Box>
              )}
            </Box>
          )}
          {collector && <ReceiptRow label="Collected by" value={collector} />}
          {/* How the collector was identified. On the beneficiary's own copy,
              so the slip says who was checked and not only what was given —
              and so an override is visible to the person it was used on. */}
          {handOver?.verification && (
            <ReceiptRow
              label="Verification"
              value={
                <Box sx={{ textAlign: "right" }}>
                  <Box sx={{ color: handOver.verification.overridden ? "warning.dark" : undefined }}>
                    {handOver.verification.summary}
                  </Box>
                  {handOver.verification.note && (
                    <Box
                      component="span"
                      sx={{ fontSize: 11, fontWeight: 400, color: "text.disabled" }}
                    >
                      {handOver.verification.note}
                    </Box>
                  )}
                </Box>
              }
            />
          )}
          <Divider sx={{ my: 0.5 }} />
          {season && <ReceiptRow label="Season" value={season.name} />}
          {dealerName && <ReceiptRow label="Dealer" value={dealerName} />}
          <ReceiptRow label="Redeemed at" value={formatLong(redeemedAt)} />
          {confirmedBy?.name && (
            <ReceiptRow
              label="Confirmed by"
              value={
                <Box sx={{ textAlign: "right" }}>
                  <Box>{confirmedBy.name}</Box>
                  {confirmedBy.email && (
                    <Box
                      component="span"
                      sx={{ fontSize: 11, fontWeight: 400, color: "text.disabled" }}
                    >
                      {confirmedBy.email}
                    </Box>
                  )}
                </Box>
              }
            />
          )}

          <Divider sx={{ my: 1 }} />
          <SignatureBlock label="Confirmed by" name={confirmedBy?.name} />
          <SignatureBlock label="Farmer" name={farmer?.full_name} />
        </Stack>
      </Box>

      <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5} sx={{ width: "100%", maxWidth: 640 }}>
        <Button
          variant="outlined"
          color="inherit"
          startIcon={<PrintIcon />}
          fullWidth
          onClick={() => window.print()}
          sx={{ fontWeight: 600 }}
        >
          Print receipt
        </Button>
        <Button
          variant="contained"
          color="primary"
          startIcon={<RefreshIcon />}
          onClick={onNext}
          fullWidth
          sx={{ fontWeight: 700 }}
        >
          Redeem next voucher
        </Button>
      </Stack>
    </Stack>
  );
}

/**
 * Printed signature line — under the divider on the receipt. Shows a name
 * (when known) and a hairline rule beneath, so the farmer and the dealer
 * can sign in ink after the receipt prints.
 */
function SignatureBlock({ label, name }: { label: string; name?: string | null }) {
  return (
    <Stack direction="row" alignItems="flex-end" gap={2} sx={{ mt: 0.5 }}>
      <Typography
        sx={{
          fontSize: 10.5,
          fontWeight: 700,
          letterSpacing: 0.5,
          textTransform: "uppercase",
          color: "text.secondary",
          minWidth: 96,
        }}
      >
        {label}
      </Typography>
      <Box sx={{ flex: 1, minWidth: 0 }}>
        {name && (
          <Typography sx={{ fontSize: 11.5, color: "text.disabled", mb: 0.25 }}>
            {name}
          </Typography>
        )}
        <Box sx={{ borderBottom: "1px solid", borderColor: "divider", height: 18 }} />
        <Typography
          sx={{
            fontSize: 9.5,
            letterSpacing: 0.6,
            textTransform: "uppercase",
            color: "text.disabled",
            mt: 0.25,
          }}
        >
          Signature · date
        </Typography>
      </Box>
    </Stack>
  );
}

function ReceiptRow({
  label,
  value,
  mono,
}: {
  label: string;
  value: React.ReactNode;
  mono?: boolean;
}) {
  return (
    <Stack direction="row" justifyContent="space-between" alignItems="center" gap={2}>
      <Typography sx={{ fontSize: 12, color: "text.secondary" }}>{label}</Typography>
      <Typography
        sx={{
          fontSize: 13,
          fontWeight: 600,
          color: "text.primary",
          fontFamily: mono ? "monospace" : undefined,
          textAlign: "right",
        }}
      >
        {value}
      </Typography>
    </Stack>
  );
}
