import { useCallback, useEffect, useState } from "react";
import { Autocomplete, Box, Button, TextField, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import AdminUnitFilters from "../components/AdminUnitFilters";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { deleteGvh, pageGvhs } from "../api";
import { useAdminDistricts, useTasOfDistrict } from "../pickers";
import type { GvhRecord } from "../types";

export default function GvhsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("locations.update");

  const { districts } = useAdminDistricts();
  const [districtId, setDistrictId] = useState<string>("");
  const [taId, setTaId] = useState<string>("");
  const { tas } = useTasOfDistrict(districtId || null);

  const [rows, setRows] = useState<GvhRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<GvhRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageGvhs({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        district_id: districtId || undefined,
        ta_id: taId || undefined,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, districtId, taId]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { setPaginationModel((p) => ({ ...p, page: 0 })); }, [search, districtId, taId]);
  useEffect(() => { setTaId(""); }, [districtId]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteGvh(toDelete.id);
      toast.success("GVH deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message ?? "Could not delete.";
      setDeleteError(msg);
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<GvhRecord>[] = [
    {
      field: "name",
      headerName: "Group Village Head",
      flex: 1.2,
      minWidth: 220,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{params.row.name}</Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}>
            {params.row.code}
          </Typography>
        </Box>
      ),
    },
    {
      field: "ta",
      headerName: "Traditional Authority",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13 }}>{params.row.traditional_authority?.name ?? "—"}</Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
            {params.row.traditional_authority?.district?.name ?? ""}
          </Typography>
        </Box>
      ),
    },
    { field: "villages_count", headerName: "Villages", width: 110, align: "right", headerAlign: "right" },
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
            { key: "edit", label: "Edit", onClick: () => navigate(`/admin-units/gvhs/${params.row.id}/edit`), hidden: !canWrite },
            { key: "delete", label: "Delete", tone: "danger", onClick: () => { setDeleteError(null); setToDelete(params.row); }, hidden: !canWrite },
          ]}
        />
      ),
    },
  ];

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "GVH" : "GVHs"}`;

  return (
    <>
      <PageHeader title="GVHs" subtitle="Group Village Heads — customary authorities within Traditional Authorities." />
      <AdminUnitFilters caption={caption}>
        <Autocomplete
          size="small"
          options={districts}
          getOptionLabel={(d) => `${d.name} (${d.code})`}
          value={districts.find((d) => d.id === districtId) ?? null}
          onChange={(_, opt) => setDistrictId(opt?.id ?? "")}
          sx={{ width: 220, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => <TextField {...params} placeholder="District" hiddenLabel />}
        />
        <Autocomplete
          size="small"
          options={tas}
          disabled={!districtId}
          getOptionLabel={(t) => t.name}
          value={tas.find((t) => t.id === taId) ?? null}
          onChange={(_, opt) => setTaId(opt?.id ?? "")}
          sx={{ width: 220, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => (
            <TextField {...params} placeholder={districtId ? "TA" : "Select district first"} hiddenLabel />
          )}
        />
      </AdminUnitFilters>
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
          noRowsOverlay: () => (search || districtId || taId) ? (
            <EmptyState
              icon={GroupsIcon}
              size="compact"
              title="No GVHs match the current filters"
              description="Try clearing a filter or adjusting your search."
              primary={{ label: "Clear all", onClick: () => { setSearch(""); setDistrictId(""); setTaId(""); }, variant: "outlined" }}
            />
          ) : (
            <EmptyState
              icon={GroupsIcon}
              title="No GVHs yet"
              description="Each Group Village Head oversees one or more villages."
              primary={canWrite ? { label: "Add GVH", onClick: () => navigate("/admin-units/gvhs/create") } : undefined}
            />
          ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search GVHs…"
            actions={
              canWrite ? (
                <Button variant="contained" size="small" startIcon={<AddIcon sx={{ fontSize: 16 }} />} onClick={() => navigate("/admin-units/gvhs/create")} sx={{ fontSize: 12.5 }}>
                  New GVH
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete GVH"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this GVH"}? Villages and any farmers tagged with it must be moved first.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => { setToDelete(null); setDeleteError(null); }}
      />
    </>
  );
}
