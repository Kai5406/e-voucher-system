import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Box, Card, CardContent, Chip, LinearProgress, Stack, Typography } from "@mui/material";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import { pageVouchers } from "../../vouchers/api";
import type { VoucherRecord } from "../../vouchers/types";

/** This beneficiary's vouchers, newest first, each one click from its page. */
export default function FarmerVouchersCard({ farmerId }: { farmerId: string }) {
  const navigate = useNavigate();
  const [rows, setRows] = useState<VoucherRecord[] | null>(null);

  useEffect(() => {
    pageVouchers({ farmer_id: farmerId, per_page: 10 })
      .then((page) => setRows(page.data))
      .catch(() => setRows([]));
  }, [farmerId]);

  return (
    <Card>
      <CardContent sx={{ p: 3 }}>
        <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 2 }}>
          <ConfirmationNumberIcon sx={{ fontSize: 18, color: "text.secondary" }} />
          <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
            Vouchers
          </Typography>
        </Stack>
        {rows === null ? (
          <LinearProgress />
        ) : rows.length === 0 ? (
          <Typography sx={{ fontSize: 13, color: "text.secondary" }}>No vouchers issued to this beneficiary yet.</Typography>
        ) : (
          <Stack spacing={1}>
            {rows.map((voucher) => (
              <Box
                key={voucher.id}
                component="a"
                href={`/vouchers/${voucher.id}`}
                onClick={(e: React.MouseEvent) => {
                  // A plain click stays in the app; ctrl/middle-click opens a tab.
                  if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                  e.preventDefault();
                  navigate(`/vouchers/${voucher.id}`);
                }}
                sx={{
                  display: "flex",
                  alignItems: "center",
                  gap: 1.5,
                  p: 1,
                  borderRadius: 1.5,
                  textDecoration: "none",
                  color: "inherit",
                  "&:hover": { bgcolor: "action.hover" },
                }}
              >
                <Typography sx={{ fontFamily: "monospace", fontWeight: 700, fontSize: 14 }}>{voucher.voucher_code}</Typography>
                <Typography sx={{ fontSize: 13, color: "text.secondary", flex: 1 }}>
                  {voucher.package_type} · {new Date(voucher.created_at).toLocaleDateString()}
                </Typography>
                <Chip size="small" label={voucher.status} sx={{ fontSize: 11, height: 22 }} />
              </Box>
            ))}
          </Stack>
        )}
      </CardContent>
    </Card>
  );
}
