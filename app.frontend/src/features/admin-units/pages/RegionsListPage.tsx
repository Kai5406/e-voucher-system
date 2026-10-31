import { useCallback, useEffect, useState } from "react";
import { Box, Button, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import PublicIcon from "@mui/icons-material/esm/Public";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { deleteRegion, pageRegions } from "../api";
import { invalidateAdminUnitCaches } from "../pickers";
import type { RegionRecord } from "../types";

export default function RegionsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("locations.update");

  const [rows, setRows] = useState<RegionRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<RegionRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageRegions({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { setPaginationModel((p) => ({ ...p, page: 0 })); }, [search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteRegion(toDelete.id);
      invalidateAdminUnitCaches("regions");
      toast.success("Region deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ?? "Could not delete.";
      setDeleteError(msg);
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<RegionRecord>[] = [
    {
      field: "name",
      headerName: "Region",
      flex: 1,
      minWidth: 220,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{params.row.name}</Typography>
          <Typography
            sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}
          >
            {params.row.code}
          </Typography>
        </Box>
      ),
    },
    {
      field: "districts_count",
      headerName: "Districts",
      width: 120,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13 }}>{params.value ?? 0}</Typography>
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 130,
      sortable: false,
      filterable: false,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <RowActions
          actions={[
            {
              key: "edit",
              label: "Edit",
              onClick: () => navigate(`/admin-units/regions/${params.row.id}/edit`),
              hidden: !canWrite,
            },
            {
              key: "delete",
              label: "Delete",
              tone: "danger",
              onClick: () => { setDeleteError(null); setToDelete(params.row); },
              hidden: !canWrite,
            },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Regions"
        subtitle="Top-level administrative units — North, Central and South. Each district belongs to a region."
      />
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
          noRowsOverlay: () =>
            search ? (
              <EmptyState
                icon={PublicIcon}
                size="compact"
                title="No regions match this search"
                description={`No results for "${search}". Try a different name or code.`}
                primary={{ label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }}
              />
            ) : (
              <EmptyState
                icon={PublicIcon}
                title="No regions yet"
                description="Add the country's regions. Districts and all other administrative units are organised under them."
                primary={
                  canWrite
                    ? { label: "Add region", onClick: () => navigate("/admin-units/regions/create") }
                    : undefined
                }
              />
            ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search regions…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/admin-units/regions/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New region
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete region"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this region"}? Districts attached must be moved first.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => { setToDelete(null); setDeleteError(null); }}
      />
    </>
  );
}
