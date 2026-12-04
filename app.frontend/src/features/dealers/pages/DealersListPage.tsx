import { useCallback, useEffect, useState } from "react";
import { Box, Button, Chip, Tooltip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import PlaceIcon from "@mui/icons-material/esm/Place";
import PlaceOutlinedIcon from "@mui/icons-material/esm/PlaceOutlined";
import StoreIcon from "@mui/icons-material/esm/Store";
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
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { deleteDealer, exportDealersCsv, pageDealers } from "../api";
import type { AccreditationStatus, AgroDealerRecord } from "../types";
import { useListUrlState } from "../../../lib/useListUrlState";

const ACC_LABEL: Record<AccreditationStatus, string> = {
  PENDING: "Pending",
  ACCREDITED: "Accredited",
  REVOKED: "Revoked",
};

const ACC_COLOR: Record<AccreditationStatus, "default" | "warning" | "success" | "error"> = {
  PENDING: "warning",
  ACCREDITED: "success",
  REVOKED: "error",
};

const FILTERS: FilterDef[] = [
  {
    key: "accreditation_status",
    label: "Status",
    options: [
      { value: "PENDING", label: "Pending" },
      { value: "ACCREDITED", label: "Accredited" },
      { value: "REVOKED", label: "Revoked" },
    ],
  },
  {
    key: "device_type",
    label: "Device",
    options: [
      { value: "SMARTPHONE", label: "Smartphone" },
      { value: "USSD", label: "USSD" },
    ],
  },
];

export default function DealersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("dealers.update");

  const [rows, setRows] = useState<AgroDealerRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);

  // Search, filters and page live in the address bar, so a record opened
  // and closed, a reload, or a shared link lands on the same rows.
  const { search, setSearch, filters, setFilters, paginationModel, setPaginationModel } = useListUrlState(25);

  const [toDelete, setToDelete] = useState<AgroDealerRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageDealers({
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

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      await deleteDealer(toDelete.id);
      toast.success("Selling point deleted.", { description: toDelete.shop_name });
      setToDelete(null);
      await load();
    } catch {
      toast.error("Unable to delete the selling point.");
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<AgroDealerRecord>[] = [
    {
      field: "shop_name",
      headerName: "Selling point",
      flex: 1.4,
      minWidth: 240,
      renderCell: (params) => (
        <IdentityCell
          icon={StoreIcon}
          shape="square"
          primary={params.row.shop_name}
          secondary={params.row.shop_code}
        />
      ),
    },
    {
      field: "suppliers",
      headerName: "Agro-dealer",
      flex: 1,
      minWidth: 160,
      sortable: false,
      valueGetter: (_value, row) => (row.suppliers ?? []).map((s) => s.code).join(", "),
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, color: params.value ? "text.primary" : "text.disabled" }}>
          {params.value || "—"}
        </Typography>
      ),
    },
    { field: "owner_name", headerName: "Owner", flex: 1, minWidth: 160 },
    {
      field: "district",
      headerName: "Location",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13, color: "text.primary", lineHeight: 1.3 }}>
            {params.row.district?.name ?? "—"}
          </Typography>
          <Typography
            sx={{
              fontSize: 11, color: "text.secondary",
              lineHeight: 1.3, fontFamily: "monospace",
            }}
          >
            {params.row.district
              ? `${params.row.district.code}${params.row.epa ? ` · ${params.row.epa.name}` : ""}${
                  params.row.district.region ? ` · ${params.row.district.region.name}` : ""
                }`
              : params.row.epa?.name ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "gps_lat",
      headerName: "GPS",
      width: 90,
      sortable: false,
      align: "center",
      headerAlign: "center",
      renderCell: (params) =>
        params.row.gps_lat != null && params.row.gps_lng != null ? (
          <Tooltip title={`${params.row.gps_lat.toFixed(5)}, ${params.row.gps_lng.toFixed(5)}`}>
            <PlaceIcon sx={{ fontSize: 18, color: "success.main" }} />
          </Tooltip>
        ) : (
          <Tooltip title="No GPS point recorded">
            <PlaceOutlinedIcon sx={{ fontSize: 18, color: "text.disabled" }} />
          </Tooltip>
        ),
    },
    {
      field: "device_type",
      headerName: "Device",
      width: 130,
      renderCell: (params) => (
        <Chip
          size="small"
          variant="outlined"
          label={params.value === "USSD" ? "USSD" : "Smartphone"}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "accreditation_status",
      headerName: "Status",
      width: 130,
      renderCell: (params) => (
        <Chip
          size="small"
          color={ACC_COLOR[params.value as AccreditationStatus]}
          label={ACC_LABEL[params.value as AccreditationStatus]}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 180,
      sortable: false,
      filterable: false,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <RowActions
          actions={[
            { key: "view", label: "View", to: `/agro-dealers/${params.row.id}` },
            {
              key: "edit",
              label: "Edit",
              to: `/agro-dealers/${params.row.id}/edit`,
              hidden: !canWrite,
            },
            {
              key: "delete",
              label: "Delete",
              tone: "danger",
              onClick: () => setToDelete(params.row),
              hidden: !canWrite,
            },
          ]}
        />
      ),
    },
  ];

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "selling point" : "selling points"}`;

  return (
    <>
      <PageHeader title="Selling points" subtitle="The places where vouchers are redeemed. Each one belongs to an agro-dealer and has one Dealer user." />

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
        <FilterChips filters={FILTERS} value={filters} onChange={setFilters} caption={caption} />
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
            const hasActive = search || Object.keys(filters).length > 0;
            return hasActive ? (
              <EmptyState
                icon={StoreIcon}
                size="compact"
                title="No dealers match the current filters"
                description="Try clearing a filter or adjusting your search."
                primary={{
                  label: "Clear all",
                  onClick: () => { setSearch(""); setFilters({}); },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={StoreIcon}
                title="No selling points registered yet"
                description="Add the places where vouchers are redeemed. Each one needs a name, owner, district and EPA."
                primary={
                  canWrite
                    ? { label: "Add first selling point", onClick: () => navigate("/agro-dealers/create") }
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
            searchPlaceholder="Search by name, code, owner, district…"
            actions={
              <>
                {can("dealers.export") && (
                  <ExportButton
                    onExport={() => exportDealersCsv({ search: search.trim() || undefined, ...filters })}
                    successMessage="Selling points exported. Check your downloads."
                  />
                )}
                {canWrite && (
                  <Button
                    variant="contained"
                    size="small"
                    startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                    onClick={() => navigate("/agro-dealers/create")}
                    sx={{ fontSize: 12.5 }}
                  >
                    New dealer
                  </Button>
                )}
              </>
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete selling point"
        message={`Delete ${toDelete?.shop_name ?? "this selling point"}? Its redemption history will be removed.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
