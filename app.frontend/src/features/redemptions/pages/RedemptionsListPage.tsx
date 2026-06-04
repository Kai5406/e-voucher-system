import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Chip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import ReceiptLongIcon from "@mui/icons-material/esm/ReceiptLong";
import { listRedemptions } from "../api";
import type { RedemptionRecord } from "../types";

const CHANNEL_LABEL: Record<string, string> = { WEB: "Web", USSD: "USSD", APP: "App" };
const TYPE_LABEL: Record<string, string> = { FERTILIZER: "Fertilizer", SEEDS: "Seeds", COMBO: "Combo" };

export default function RedemptionsListPage() {
  const [rows, setRows] = useState<RedemptionRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    try { setRows(await listRedemptions()); } finally { setLoading(false); }
  }, []);

  useEffect(() => { void load(); }, [load]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        (r.voucher?.voucher_code ?? "").toLowerCase().includes(q) ||
        (r.agro_dealer?.shop_name ?? "").toLowerCase().includes(q) ||
        (r.agro_dealer?.shop_code ?? "").toLowerCase().includes(q),
    );
  }, [rows, search]);

  const columns: GridColDef<RedemptionRecord>[] = [
    {
      field: "redeemed_at",
      headerName: "When",
      width: 170,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {params.value ? new Date(params.value as string).toLocaleString() : "—"}
        </Typography>
      ),
    },
    {
      field: "voucher",
      headerName: "Voucher",
      flex: 1.2,
      minWidth: 200,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, fontFamily: "monospace", lineHeight: 1.3 }}>
            {params.row.voucher?.voucher_code ?? "—"}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
            {TYPE_LABEL[params.row.voucher?.package_type ?? ""] ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "agro_dealer",
      headerName: "Dealer",
      flex: 1.2,
      minWidth: 200,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, lineHeight: 1.3 }}>
            {params.row.agro_dealer?.shop_name ?? "—"}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace", lineHeight: 1.3 }}>
            {params.row.agro_dealer?.shop_code ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "channel",
      headerName: "Channel",
      width: 110,
      renderCell: (params) => (
        <Chip
          size="small"
          variant="outlined"
          label={CHANNEL_LABEL[params.value as string] ?? params.value}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader title="Redemptions" subtitle="Audit trail of every voucher redemption across the programme." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        slots={{
          noRowsOverlay: () =>
            search ? (
              <EmptyState
                icon={ReceiptLongIcon}
                size="compact"
                title="No redemptions match this search"
                description={`Nothing for "${search}". Try a different voucher code or dealer.`}
                primary={{ label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }}
              />
            ) : (
              <EmptyState
                icon={ReceiptLongIcon}
                title="No redemptions yet"
                description="Once dealers start scanning vouchers in the field, every redemption will appear here with its voucher, dealer, and channel."
              />
            ),
        }}
        sx={{ "& .MuiDataGrid-overlay": { bgcolor: "transparent" } }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search voucher code or dealer…"
          />
        }
      />
    </>
  );
}
