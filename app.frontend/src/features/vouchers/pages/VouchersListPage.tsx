import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Button, Chip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import IdentityCell from "../../../components/resource/IdentityCell";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import { useAuth } from "../../../context/AuthContext";
import { cancelVoucher, deleteVoucher, listVouchers } from "../api";
import type { VoucherPackageType, VoucherRecord, VoucherStatus } from "../types";

const STATUS_LABEL: Record<VoucherStatus, string> = {
  ISSUED: "Issued",
  REDEEMED: "Redeemed",
  CANCELLED: "Cancelled",
  EXPIRED: "Expired",
};

const STATUS_COLOR: Record<VoucherStatus, "default" | "primary" | "success" | "warning" | "error"> = {
  ISSUED: "primary",
  REDEEMED: "success",
  CANCELLED: "default",
  EXPIRED: "warning",
};

const TYPE_LABEL: Record<VoucherPackageType, string> = {
  FERTILIZER: "Fertilizer",
  SEEDS: "Seeds",
  COMBO: "Combo",
};

const TYPE_COLOR: Record<VoucherPackageType, "primary" | "warning" | "success"> = {
  FERTILIZER: "success",
  SEEDS: "warning",
  COMBO: "primary",
};

export default function VouchersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const canAllocate = can("vouchers.allocate");
  const canCancel = can("vouchers.cancel");
  const canDelete = can("vouchers.delete");
  const [rows, setRows] = useState<VoucherRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<VoucherRecord | null>(null);
  const [toCancel, setToCancel] = useState<VoucherRecord | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try { setRows(await listVouchers()); } finally { setLoading(false); }
  }, []);

  useEffect(() => { void load(); }, [load]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (v) =>
        v.voucher_code.toLowerCase().includes(q) ||
        (v.farmer?.full_name ?? "").toLowerCase().includes(q) ||
        (v.farmer?.farmer_code ?? "").toLowerCase().includes(q) ||
        (v.package?.name ?? "").toLowerCase().includes(q) ||
        (v.group?.name ?? "").toLowerCase().includes(q),
    );
  }, [rows, search]);

  const confirmCancel = async () => {
    if (!toCancel) return;
    setBusy(true);
    try { await cancelVoucher(toCancel.id); setToCancel(null); await load(); } finally { setBusy(false); }
  };
  const confirmDelete = async () => {
    if (!toDelete) return;
    setBusy(true);
    try { await deleteVoucher(toDelete.id); setToDelete(null); await load(); } finally { setBusy(false); }
  };

  const columns: GridColDef<VoucherRecord>[] = [
    {
      field: "voucher_code",
      headerName: "Voucher",
      flex: 1.2,
      minWidth: 240,
      renderCell: (params) => (
        <IdentityCell
          icon={ConfirmationNumberIcon}
          shape="square"
          tone="neutral"
          primary={
            <Box component="span" sx={{ fontFamily: "monospace" }}>{params.row.voucher_code}</Box>
          }
          secondary={params.row.farmer?.full_name ?? "—"}
          monoSecondary={false}
        />
      ),
    },
    {
      field: "package",
      headerName: "Package",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 500, lineHeight: 1.3 }}>
            {params.row.package?.name ?? "—"}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
            {params.row.season?.name ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "package_type",
      headerName: "Type",
      width: 120,
      renderCell: (params) => (
        <Chip
          size="small"
          color={TYPE_COLOR[params.value as VoucherPackageType]}
          label={TYPE_LABEL[params.value as VoucherPackageType]}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "status",
      headerName: "Status",
      width: 120,
      renderCell: (params) => (
        <Chip
          size="small"
          color={STATUS_COLOR[params.value as VoucherStatus]}
          label={STATUS_LABEL[params.value as VoucherStatus]}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "issued_at",
      headerName: "Issued",
      width: 130,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {params.value ? new Date(params.value as string).toLocaleDateString() : "—"}
        </Typography>
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 220,
      sortable: false,
      filterable: false,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <RowActions
          actions={[
            { key: "view", label: "View", onClick: () => navigate(`/vouchers/${params.row.id}`) },
            {
              key: "cancel",
              label: "Cancel",
              onClick: () => setToCancel(params.row),
              disabled: params.row.status !== "ISSUED",
              hidden: !canCancel,
            },
            {
              key: "delete",
              label: "Delete",
              tone: "danger",
              onClick: () => setToDelete(params.row),
              hidden: !canDelete,
            },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader title="Vouchers" subtitle="Issued, redeemed and cancelled vouchers across all seasons." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        slots={{
          noRowsOverlay: () =>
            search ? (
              <EmptyState
                icon={ConfirmationNumberIcon}
                size="compact"
                title="No vouchers match this search"
                description={`Nothing for "${search}". Try a different code, farmer, or package.`}
                primary={{ label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }}
              />
            ) : (
              <EmptyState
                icon={ConfirmationNumberIcon}
                title="No vouchers allocated yet"
                description="Allocate vouchers to validated farmers from active package bundles. Dealers can then redeem them in the field."
                primary={
                  canAllocate
                    ? { label: "Allocate first voucher", onClick: () => navigate("/vouchers/create") }
                    : undefined
                }
              />
            ),
        }}
        sx={{ "& .MuiDataGrid-overlay": { bgcolor: "transparent" } }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search by code, farmer, package…"
            actions={
              canAllocate ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/vouchers/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  Allocate voucher
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toCancel)}
        title="Cancel voucher"
        message={`Cancel voucher ${toCancel?.voucher_code ?? ""}? The farmer will be allowed to receive this package again.`}
        confirmLabel="Cancel voucher"
        loading={busy}
        onConfirm={confirmCancel}
        onClose={() => setToCancel(null)}
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete voucher"
        message={`Permanently delete voucher ${toDelete?.voucher_code ?? ""}? This bypasses audit history — usually you want Cancel.`}
        confirmLabel="Delete"
        loading={busy}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
