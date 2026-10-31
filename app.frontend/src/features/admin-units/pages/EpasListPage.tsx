import { useCallback, useEffect, useState } from "react";
import { Autocomplete, Box, Button, TextField, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import GrassIcon from "@mui/icons-material/esm/Grass";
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
import { deleteEpa, pageEpas } from "../api";
import { useAdminDistricts } from "../pickers";
import type { EpaRecord } from "../types";

export default function EpasListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("locations.update");

  const { districts } = useAdminDistricts();
  const [districtId, setDistrictId] = useState<string>("");

  const [rows, setRows] = useState<EpaRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<EpaRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageEpas({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        district_id: districtId || undefined,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, districtId]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { setPaginationModel((p) => ({ ...p, page: 0 })); }, [search, districtId]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteEpa(toDelete.id);
      toast.success("EPA deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message ?? "Could not delete.";
      setDeleteError(msg);
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<EpaRecord>[] = [
    {
      field: "name",
      headerName: "EPA",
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
      field: "district",
      headerName: "District",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) =>
        params.row.district ? (
          <Typography sx={{ fontSize: 13 }}>{params.row.district.name}</Typography>
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>
        ),
    },
    { field: "sections_count", headerName: "Sections", width: 110, align: "right", headerAlign: "right" },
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
            { key: "edit", label: "Edit", onClick: () => navigate(`/admin-units/epas/${params.row.id}/edit`), hidden: !canWrite },
            { key: "delete", label: "Delete", tone: "danger", onClick: () => { setDeleteError(null); setToDelete(params.row); }, hidden: !canWrite },
          ]}
        />
      ),
    },
  ];

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "EPA" : "EPAs"}`;

  return (
    <>
      <PageHeader title="EPAs" subtitle="Extension Planning Areas — the Ministry of Agriculture's field unit." />
      <AdminUnitFilters caption={caption}>
        <Autocomplete
          size="small"
          options={districts}
          getOptionLabel={(d) => `${d.name} (${d.code})`}
          value={districts.find((d) => d.id === districtId) ?? null}
          onChange={(_, opt) => setDistrictId(opt?.id ?? "")}
          sx={{ width: 240, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => <TextField {...params} placeholder="District" hiddenLabel />}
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
          noRowsOverlay: () => (search || districtId) ? (
            <EmptyState
              icon={GrassIcon}
              size="compact"
              title="No EPAs match the current filters"
              description="Try clearing a filter or adjusting your search."
              primary={{ label: "Clear all", onClick: () => { setSearch(""); setDistrictId(""); }, variant: "outlined" }}
            />
          ) : (
            <EmptyState
              icon={GrassIcon}
              title="No EPAs yet"
              description="EPAs contain the sections under which farmers are registered."
              primary={canWrite ? { label: "Add EPA", onClick: () => navigate("/admin-units/epas/create") } : undefined}
            />
          ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search EPAs…"
            actions={
              canWrite ? (
                <Button variant="contained" size="small" startIcon={<AddIcon sx={{ fontSize: 16 }} />} onClick={() => navigate("/admin-units/epas/create")} sx={{ fontSize: 12.5 }}>
                  New EPA
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete EPA"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this EPA"}? Sections, groups, and dealers attached must be moved first.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => { setToDelete(null); setDeleteError(null); }}
      />
    </>
  );
}
