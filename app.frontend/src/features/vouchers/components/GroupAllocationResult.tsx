import { Alert, Box, Button, Chip, Divider, Stack, Typography } from "@mui/material";
import ReplayIcon from "@mui/icons-material/esm/Replay";
import ListAltIcon from "@mui/icons-material/esm/ListAlt";
import type { GroupAllocationReport } from "../types";
import { PACKAGE_TYPE_LABELS } from "../../packages/types";

interface GroupAllocationResultProps {
  report: GroupAllocationReport;
  onRunAnother: () => void;
  onViewVouchers: () => void;
}

const TYPE_LABEL: Record<string, string> = PACKAGE_TYPE_LABELS;

/**
 * A run that issued nothing is still a run that succeeded — the group was
 * already covered, or its members are not validated yet. Reporting that as a
 * failure would send an officer hunting for a fault that does not exist, so
 * the outcome is only ever information or success, and every farmer passed
 * over is named with the reason that applied to them.
 */
export default function GroupAllocationResult({
  report,
  onRunAnother,
  onViewVouchers,
}: GroupAllocationResultProps) {
  const { members, issued, skipped } = report;
  const complete = issued > 0 && skipped === 0;

  const headline =
    members === 0
      ? "This group has no members yet."
      : issued === 0
        ? "No vouchers to issue."
        : skipped === 0
          ? `Issued ${issued} voucher${issued === 1 ? "" : "s"}.`
          : `Issued ${issued} of ${members} — ${skipped} skipped.`;

  const detail =
    members === 0
      ? "Register the group's members first, then run the allocation again."
      : issued === 0
        ? "Every member either already holds this entitlement or is not validated yet. The reasons are listed below."
        : skipped === 0
          ? "A voucher was issued to every member of the group."
          : "The skipped members are listed below. Resolve the reasons and run the allocation again; members already issued a voucher are skipped and will not receive a second one.";

  return (
    <Stack spacing={2}>
      <Alert severity={complete ? "success" : "info"}>
        <Typography sx={{ fontSize: 13.5, fontWeight: 700 }}>{headline}</Typography>
        <Typography sx={{ fontSize: 12.5, mt: 0.25, lineHeight: 1.5 }}>{detail}</Typography>
      </Alert>

      <Box
        sx={{
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          overflow: "hidden",
        }}
      >
        <Stack
          direction={{ xs: "column", sm: "row" }}
          alignItems={{ sm: "center" }}
          justifyContent="space-between"
          gap={1}
          sx={{ px: 2.5, py: 1.75, borderBottom: 1, borderColor: "divider", bgcolor: "rgba(0,110,182,0.04)" }}
        >
          <Box sx={{ lineHeight: 1.3 }}>
            <Typography sx={{ fontSize: 13.5, fontWeight: 700 }}>{report.group.name}</Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}>
              {report.group.group_code}
            </Typography>
          </Box>
          <Stack direction="row" alignItems="center" gap={1}>
            <Typography sx={{ fontSize: 12.5, fontWeight: 600 }}>{report.package.name}</Typography>
            <Chip
              size="small"
              label={TYPE_LABEL[report.package.type] ?? report.package.type}
              sx={{ fontSize: 11, height: 20, fontWeight: 600 }}
            />
          </Stack>
        </Stack>

        <Box
          sx={{
            display: "grid",
            gridTemplateColumns: "repeat(3, 1fr)",
          }}
        >
          <Tally label="Considered" value={members} />
          <Tally label="Issued" value={issued} accent="primary.dark" />
          <Tally label="Skipped" value={skipped} accent={skipped > 0 ? "warning.dark" : undefined} />
        </Box>
      </Box>

      {report.skipped_details.length > 0 && (
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            overflow: "hidden",
          }}
        >
          <Box sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider" }}>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
              }}
            >
              Skipped · {report.skipped_details.length}
            </Typography>
          </Box>
          <Stack divider={<Divider />}>
            {report.skipped_details.map((skip) => (
              <Box
                key={skip.farmer_id}
                sx={{
                  px: 2.5,
                  py: 1.5,
                  display: "grid",
                  gridTemplateColumns: { xs: "1fr", md: "minmax(0, 240px) minmax(0, 1fr)" },
                  gap: { xs: 0.25, md: 2 },
                  alignItems: "baseline",
                }}
              >
                <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                  <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{skip.farmer_name}</Typography>
                  <Typography
                    sx={{ fontSize: 11, color: "text.secondary", fontFamily: "monospace" }}
                  >
                    {skip.farmer_code}
                  </Typography>
                </Box>
                <Typography sx={{ fontSize: 12.5, color: "text.secondary", lineHeight: 1.5 }}>
                  {skip.reason}
                </Typography>
              </Box>
            ))}
          </Stack>
        </Box>
      )}

      {report.vouchers.length > 0 && (
        <Box
          sx={{
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "background.paper",
            overflow: "hidden",
          }}
        >
          <Box sx={{ px: 2.5, py: 1.5, borderBottom: 1, borderColor: "divider" }}>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
              }}
            >
              Issued · {report.vouchers.length}
            </Typography>
          </Box>
          <Stack divider={<Divider />}>
            {report.vouchers.map((voucher) => (
              <Stack
                key={voucher.id}
                direction="row"
                alignItems="center"
                justifyContent="space-between"
                gap={2}
                sx={{ px: 2.5, py: 1.25 }}
              >
                <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                  <Typography sx={{ fontSize: 13, fontWeight: 600 }}>
                    {voucher.farmer?.full_name ?? "—"}
                  </Typography>
                  <Typography
                    sx={{ fontSize: 11, color: "text.secondary", fontFamily: "monospace" }}
                  >
                    {voucher.farmer?.farmer_code}
                  </Typography>
                </Box>
                <Typography
                  sx={{ fontSize: 12.5, fontWeight: 700, fontFamily: "monospace", flexShrink: 0 }}
                >
                  {voucher.voucher_code}
                </Typography>
              </Stack>
            ))}
          </Stack>
        </Box>
      )}

      <Stack direction="row" gap={1.5} flexWrap="wrap">
        <Button
          variant="contained"
          color="primary"
          startIcon={<ListAltIcon sx={{ fontSize: 16 }} />}
          onClick={onViewVouchers}
          sx={{ fontWeight: 700 }}
        >
          View vouchers
        </Button>
        <Button
          variant="outlined"
          color="inherit"
          startIcon={<ReplayIcon sx={{ fontSize: 16 }} />}
          onClick={onRunAnother}
          sx={{ fontWeight: 600 }}
        >
          Run another allocation
        </Button>
      </Stack>
    </Stack>
  );
}

function Tally({
  label,
  value,
  accent,
}: {
  label: string;
  value: number;
  accent?: string;
}) {
  return (
    <Box sx={{ px: 2.5, py: 2, borderRight: 1, borderColor: "divider", "&:last-of-type": { borderRight: 0 } }}>
      <Typography
        sx={{
          fontSize: 10.5,
          fontWeight: 700,
          letterSpacing: 0.5,
          textTransform: "uppercase",
          color: "text.disabled",
        }}
      >
        {label}
      </Typography>
      <Typography
        sx={{
          fontFamily: '"Albert Sans", sans-serif',
          fontSize: 24,
          fontWeight: 700,
          lineHeight: 1.2,
          color: accent ?? "text.primary",
        }}
      >
        {value}
      </Typography>
    </Box>
  );
}
