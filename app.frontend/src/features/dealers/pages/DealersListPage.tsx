import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Button, Chip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import StoreIcon from "@mui/icons-material/esm/Store";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import IdentityCell from "../../../components/resource/IdentityCell";
import { useAuth } from "../../../context/AuthContext";
import { deleteDealer, listDealers } from "../api";
import type { AccreditationStatus, AgroDealerRecord } from "../types";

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

export default function DealersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("dealers.update");
  const [rows, setRows] = useState<AgroDealerRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<AgroDealerRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try { setRows(await listDealers()); } finally { setLoading(false); }
  }, []);

  useEffect(() => { void load(); }, [load]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (d) =>
        d.shop_name.toLowerCase().includes(q) ||
        d.shop_code.toLowerCase().includes(q) ||
        d.owner_name.toLowerCase().includes(q) ||
        d.district.toLowerCase().includes(q),
    );
  }, [rows, search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try { await deleteDealer(toDelete.id); setToDelete(null); await load(); } finally { setDeleting(false); }
  };

  const columns: GridColDef<AgroDealerRecord>[] = [
    {
      field: "shop_name",
      headerName: "Shop",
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
    { field: "owner_name", headerName: "Owner", flex: 1, minWidth: 160 },
    {
      field: "district",
      headerName: "Location",
      flex: 1,
      minWidth: 160,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13, color: "text.primary", lineHeight: 1.3 }}>
            {params.row.district}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
            {params.row.epa}
          </Typography>
        </Box>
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
            { key: "view", label: "View", onClick: () => navigate(`/agro-dealers/${params.row.id}`) },
            {
              key: "edit",
              label: "Edit",
              onClick: () => navigate(`/agro-dealers/${params.row.id}/edit`),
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

  return (
    <>
      <PageHeader title="Agro-dealers" subtitle="Accredited shops authorized to redeem vouchers for farmers." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search by name, code, owner, district…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/agro-dealers/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New dealer
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete agro-dealer"
        message={`Delete ${toDelete?.shop_name ?? "this dealer"}? Their redemption history will be removed.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
