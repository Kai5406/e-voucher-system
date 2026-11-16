import { useCallback, useEffect, useState } from "react";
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
import FilterChips, { type FilterDef } from "../../../components/resource/FilterChips";
import IdentityCell from "../../../components/resource/IdentityCell";
import ExportButton from "../../../components/resource/ExportButton";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { cancelVoucher, deleteVoucher, exportVouchersCsv, pageVouchers } from "../api";
import type { VoucherPackageType, VoucherRecord, VoucherStatus } from "../types";
import { PACKAGE_TYPE_LABELS, PACKAGE_TYPE_TONES, type PackageTypeTone } from "../../packages/types";

const STATUS_LABEL: Record<VoucherStatus, string> = {
  ISSUED: "Issued",
  PARTIALLY_REDEEMED: "Partially redeemed",
  REDEEMED: "Redeemed",
  CANCELLED: "Cancelled",
  EXPIRED: "Expired",
};

const STATUS_COLOR: Record<VoucherStatus, "default" | "primary" | "success" | "warning" | "error"> = {
  ISSUED: "primary",
  PARTIALLY_REDEEMED: "warning",
  REDEEMED: "success",
  CANCELLED: "default",
  EXPIRED: "warning",
};

const TYPE_LABEL: Record<string, string> = PACKAGE_TYPE_LABELS;

const TYPE_COLOR: Record<string, PackageTypeTone> = PACKAGE_TYPE_TONES;

const FILTERS: FilterDef[] = [
  {
    key: "status",
    label: "Status",
    options: [
      { value: "ISSUED", label: "Issued" },
      { value: "PARTIALLY_REDEEMED", label: "Partially redeemed" },
      { value: "REDEEMED", label: "Redeemed" },
      { value: "CANCELLED", label: "Cancelled" },
      { value: "EXPIRED", label: "Expired" },
    ],
  },
  {
    key: "package_type",
    label: "Type",
    options: [
      { value: "FERTILIZER", label: "Fertilizer" },
      { value: "SEEDS", label: "Seeds" },
      { value: "PESTICIDES", label: "Pesticides" },
      { value: "COMBO", label: "Combo" },
    ],
  },
];

export default function VouchersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canAllocate = can("vouchers.allocate");
  const canCancel = can("vouchers.cancel");
  const canDelete = can("vouchers.delete");

  const [rows, setRows] = useState<VoucherRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);

  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<Record<string, string>>({});
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<VoucherRecord | null>(null);
  const [toCancel, setToCancel] = useState<VoucherRecord | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageVouchers({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        ...filters,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, filters]);

  useEffect(() => { void load(); }, [load]);

  useEffect(() => {
    setPaginationModel((p) => ({ ...p, page: 0 }));
  }, [search, filters]);

  const confirmCancel = async () => {
    if (!toCancel) return;
    setBusy(true);
    try {
      await cancelVoucher(toCancel.id);
      toast.success("Voucher cancelled.", { description: toCancel.voucher_code });
      setToCancel(null);
      await load();
    } catch {
      toast.error("Unable to cancel the voucher.");
    } finally {
      setBusy(false);
    }
  };
  const confirmDelete = async () => {
    if (!toDelete) return;
    setBusy(true);
    try {
      await deleteVoucher(toDelete.id);
      toast.success("Voucher deleted.", { description: toDelete.voucher_code });
      setToDelete(null);
      await load();
    } catch {
      toast.error("Unable to delete the voucher.");
    } finally {
      setBusy(false);
    }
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

  const filteredCaption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "voucher" : "vouchers"}`;

  return (
    <>
      <PageHeader title="Vouchers" subtitle="Issued, redeemed and cancelled vouchers across all seasons." />

      <Box
        sx={{
          mb: 1.5,
          px: 2,
          py: 1,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
        }}
      >
        <FilterChips
          filters={FILTERS}
          value={filters}
          onChange={setFilters}
          caption={filteredCaption}
        />
      </Box>

      <ResourceTable
        rows={rows}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        paginationMode="server"
        rowCount={rowCount}
        paginationModel={paginationModel}
        onPaginationModelChange={setPaginationModel}
        pageSizeOptions={[10, 25, 50, 100]}
        slots={{
          noRowsOverlay: () => {
            const hasActiveFilters = search || Object.keys(filters).length > 0;
            return hasActiveFilters ? (
              <EmptyState
                icon={ConfirmationNumberIcon}
                size="compact"
                title="No vouchers match the current filters"
                description="Try clearing a filter or adjusting your search."
                primary={{
                  label: "Clear all",
                  onClick: () => {
                    setSearch("");
                    setFilters({});
                  },
                  variant: "outlined",
                }}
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
            );
          },
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search by code, farmer, package, group…"
            actions={
              <>
                {can("vouchers.export") && (
                  <ExportButton
                    onExport={() => exportVouchersCsv({ search: search.trim() || undefined, ...filters })}
                    successMessage="Vouchers exported. Check your downloads."
                  />
                )}
                {canAllocate && (
                  <Button
                    variant="contained"
                    size="small"
                    startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                    onClick={() => navigate("/vouchers/create")}
                    sx={{ fontSize: 12.5 }}
                  >
                    Allocate voucher
                  </Button>
                )}
              </>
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
        message={`Permanently delete voucher ${toDelete?.voucher_code ?? ""}? This bypasses the audit history; cancelling the voucher is normally the appropriate action.`}
        confirmLabel="Delete"
        loading={busy}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
