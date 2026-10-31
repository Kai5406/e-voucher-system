import { useCallback, useEffect, useState } from "react";
import { Autocomplete, Box, Button, TextField, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import HomeWorkIcon from "@mui/icons-material/esm/HomeWork";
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
import { deleteVillage, pageVillages } from "../api";
import { useAdminDistricts, useGvhsOfTa, useTasOfDistrict } from "../pickers";
import type { VillageRecord } from "../types";

export default function VillagesListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("locations.update");

  const { districts } = useAdminDistricts();
  const [districtId, setDistrictId] = useState<string>("");
  const [taId, setTaId] = useState<string>("");
  const [gvhId, setGvhId] = useState<string>("");
  const { tas } = useTasOfDistrict(districtId || null);
  const { gvhs } = useGvhsOfTa(taId || null);

  const [rows, setRows] = useState<VillageRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<VillageRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageVillages({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        district_id: districtId || undefined,
        ta_id: taId || undefined,
        gvh_id: gvhId || undefined,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, districtId, taId, gvhId]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { setPaginationModel((p) => ({ ...p, page: 0 })); }, [search, districtId, taId, gvhId]);
  useEffect(() => { setTaId(""); setGvhId(""); }, [districtId]);
  useEffect(() => { setGvhId(""); }, [taId]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteVillage(toDelete.id);
      toast.success("Village deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message ?? "Could not delete.";
      setDeleteError(msg);
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<VillageRecord>[] = [
    {
      field: "name",
      headerName: "Village",
      flex: 1.1,
      minWidth: 200,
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
      field: "gvh",
      headerName: "GVH · TA · District",
      flex: 1.3,
      minWidth: 240,
      sortable: false,
      renderCell: (params) => {
        const gvh = params.row.group_village_head;
        const ta = gvh?.traditional_authority;
        return (
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography sx={{ fontSize: 13 }}>{gvh?.name ?? "—"}</Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
              {[ta?.name, ta?.district?.name].filter(Boolean).join(" · ")}
            </Typography>
          </Box>
        );
      },
    },
    { field: "sections_count", headerName: "Sections", width: 100, align: "right", headerAlign: "right" },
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
            { key: "edit", label: "Edit", onClick: () => navigate(`/admin-units/villages/${params.row.id}/edit`), hidden: !canWrite },
            { key: "delete", label: "Delete", tone: "danger", onClick: () => { setDeleteError(null); setToDelete(params.row); }, hidden: !canWrite },
          ]}
        />
      ),
    },
  ];

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "village" : "villages"}`;

  return (
    <>
      <PageHeader title="Villages" subtitle="The lowest customary unit. Approximately 10,000 villages nationally — filter by district before browsing." />
      <AdminUnitFilters caption={caption}>
        <Autocomplete
          size="small"
          options={districts}
          getOptionLabel={(d) => `${d.name} (${d.code})`}
          value={districts.find((d) => d.id === districtId) ?? null}
          onChange={(_, opt) => setDistrictId(opt?.id ?? "")}
          sx={{ width: 200, bgcolor: "background.paper" }}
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
          sx={{ width: 200, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => (
            <TextField {...params} placeholder={districtId ? "TA" : "Select district first"} hiddenLabel />
          )}
        />
        <Autocomplete
          size="small"
          options={gvhs}
          disabled={!taId}
          getOptionLabel={(g) => g.name}
          value={gvhs.find((g) => g.id === gvhId) ?? null}
          onChange={(_, opt) => setGvhId(opt?.id ?? "")}
          sx={{ width: 200, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => (
            <TextField {...params} placeholder={taId ? "GVH" : "Select TA first"} hiddenLabel />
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
          noRowsOverlay: () => (search || districtId || taId || gvhId) ? (
            <EmptyState
              icon={HomeWorkIcon}
              size="compact"
              title="No villages match the current filters"
              description="Try clearing a filter or adjusting your search."
              primary={{ label: "Clear all", onClick: () => { setSearch(""); setDistrictId(""); setTaId(""); setGvhId(""); }, variant: "outlined" }}
            />
          ) : (
            <EmptyState
              icon={HomeWorkIcon}
              title="No villages yet"
              description="Villages record where farmers reside. Each village may be linked to one or more sections."
              primary={canWrite ? { label: "Add village", onClick: () => navigate("/admin-units/villages/create") } : undefined}
            />
          ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search villages…"
            actions={
              canWrite ? (
                <Button variant="contained" size="small" startIcon={<AddIcon sx={{ fontSize: 16 }} />} onClick={() => navigate("/admin-units/villages/create")} sx={{ fontSize: 12.5 }}>
                  New village
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete village"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this village"}? Any farmers tagged with it must be moved first.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => { setToDelete(null); setDeleteError(null); }}
      />
    </>
  );
}
