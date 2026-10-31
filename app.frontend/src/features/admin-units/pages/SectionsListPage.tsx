import { useCallback, useEffect, useState } from "react";
import { Autocomplete, Box, Button, TextField, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import AgricultureIcon from "@mui/icons-material/esm/Agriculture";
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
import { deleteSection, pageSections } from "../api";
import { useAdminDistricts, useEpasOfDistrict } from "../pickers";
import type { SectionRecord } from "../types";

export default function SectionsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("locations.update");

  const { districts } = useAdminDistricts();
  const [districtId, setDistrictId] = useState<string>("");
  const [epaId, setEpaId] = useState<string>("");
  const { epas } = useEpasOfDistrict(districtId || null);

  const [rows, setRows] = useState<SectionRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<SectionRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageSections({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        district_id: districtId || undefined,
        epa_id: epaId || undefined,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, districtId, epaId]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { setPaginationModel((p) => ({ ...p, page: 0 })); }, [search, districtId, epaId]);
  useEffect(() => { setEpaId(""); }, [districtId]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteSection(toDelete.id);
      toast.success("Section deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message ?? "Could not delete.";
      setDeleteError(msg);
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<SectionRecord>[] = [
    {
      field: "name",
      headerName: "Section",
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
      field: "epa",
      headerName: "EPA · District",
      flex: 1.1,
      minWidth: 220,
      sortable: false,
      renderCell: (params) => {
        const epa = params.row.extension_planning_area;
        return (
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography sx={{ fontSize: 13 }}>{epa?.name ?? "—"}</Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
              {epa?.district?.name ?? ""}
            </Typography>
          </Box>
        );
      },
    },
    { field: "villages_count", headerName: "Villages", width: 100, align: "right", headerAlign: "right" },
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
            { key: "edit", label: "Edit", onClick: () => navigate(`/admin-units/sections/${params.row.id}/edit`), hidden: !canWrite },
            { key: "delete", label: "Delete", tone: "danger", onClick: () => { setDeleteError(null); setToDelete(params.row); }, hidden: !canWrite },
          ]}
        />
      ),
    },
  ];

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "section" : "sections"}`;

  return (
    <>
      <PageHeader title="Sections" subtitle="The lowest agricultural extension units. Each EPA contains one or more sections, and each section serves one or more villages." />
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
          options={epas}
          disabled={!districtId}
          getOptionLabel={(e) => e.name}
          value={epas.find((e) => e.id === epaId) ?? null}
          onChange={(_, opt) => setEpaId(opt?.id ?? "")}
          sx={{ width: 220, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => (
            <TextField {...params} placeholder={districtId ? "EPA" : "Select district first"} hiddenLabel />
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
          noRowsOverlay: () => (search || districtId || epaId) ? (
            <EmptyState
              icon={AgricultureIcon}
              size="compact"
              title="No sections match the current filters"
              description="Try clearing a filter or adjusting your search."
              primary={{ label: "Clear all", onClick: () => { setSearch(""); setDistrictId(""); setEpaId(""); }, variant: "outlined" }}
            />
          ) : (
            <EmptyState
              icon={AgricultureIcon}
              title="No sections yet"
              description="Sections link an EPA to the villages it serves."
              primary={canWrite ? { label: "Add section", onClick: () => navigate("/admin-units/sections/create") } : undefined}
            />
          ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search sections…"
            actions={
              canWrite ? (
                <Button variant="contained" size="small" startIcon={<AddIcon sx={{ fontSize: 16 }} />} onClick={() => navigate("/admin-units/sections/create")} sx={{ fontSize: 12.5 }}>
                  New section
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete section"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this section"}? Any farmers tagged with it must be moved first.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => { setToDelete(null); setDeleteError(null); }}
      />
    </>
  );
}
