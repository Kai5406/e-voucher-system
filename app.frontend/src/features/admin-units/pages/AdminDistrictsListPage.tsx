import { useCallback, useEffect, useState } from "react";
import { Autocomplete, Box, Button, Chip, TextField, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import LocationCityIcon from "@mui/icons-material/esm/LocationCity";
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
import { deleteAdminDistrict, pageAdminDistricts } from "../api";
import { invalidateAdminUnitCaches, useAdminRegions } from "../pickers";
import type { AdminDistrictRecord } from "../types";

export default function AdminDistrictsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("locations.update");

  const { regions } = useAdminRegions();
  const [regionId, setRegionId] = useState<string>("");

  const [rows, setRows] = useState<AdminDistrictRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [toDelete, setToDelete] = useState<AdminDistrictRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageAdminDistricts({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        region_id: regionId || undefined,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, regionId]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { setPaginationModel((p) => ({ ...p, page: 0 })); }, [search, regionId]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteAdminDistrict(toDelete.id);
      invalidateAdminUnitCaches("districts");
      toast.success("District deleted.", { description: toDelete.name });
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

  const columns: GridColDef<AdminDistrictRecord>[] = [
    {
      field: "name",
      headerName: "District",
      flex: 1,
      minWidth: 220,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>{params.row.name}</Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace" }}>
            {params.row.code}
            {params.row.vote_code ? ` · vote ${params.row.vote_code}` : ""}
          </Typography>
        </Box>
      ),
    },
    {
      field: "region",
      headerName: "Region",
      flex: 0.7,
      minWidth: 150,
      sortable: false,
      renderCell: (params) =>
        params.row.region ? (
          <Chip size="small" label={params.row.region.name} sx={{ fontSize: 11, height: 22 }} />
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>
        ),
    },
    {
      field: "epas_count",
      headerName: "EPAs",
      width: 90,
      align: "right",
      headerAlign: "right",
    },
    {
      field: "tas_count",
      headerName: "TAs",
      width: 90,
      align: "right",
      headerAlign: "right",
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
              onClick: () => navigate(`/admin-units/districts/${params.row.id}/edit`),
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

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "district" : "districts"}`;

  return (
    <>
      <PageHeader
        title="Districts"
        subtitle="Agricultural districts (BLK, LLE, LLW, DAE, DAW, MZN, MZS). Each group and dealer is assigned to a district."
      />
      <AdminUnitFilters caption={caption}>
        <Autocomplete
          size="small"
          options={regions}
          getOptionLabel={(r) => `${r.name} (${r.code})`}
          value={regions.find((r) => r.id === regionId) ?? null}
          onChange={(_, opt) => setRegionId(opt?.id ?? "")}
          sx={{ width: 240, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.id === v.id}
          renderInput={(params) => <TextField {...params} placeholder="Region" hiddenLabel />}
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
          noRowsOverlay: () => {
            const hasFilter = search || regionId;
            return hasFilter ? (
              <EmptyState
                icon={LocationCityIcon}
                size="compact"
                title="No districts match the current filters"
                description="Try clearing a filter or adjusting your search."
                primary={{
                  label: "Clear all",
                  onClick: () => { setSearch(""); setRegionId(""); },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={LocationCityIcon}
                title="No districts yet"
                description="Districts are referenced by every group and dealer in the system."
                primary={
                  canWrite
                    ? { label: "Add district", onClick: () => navigate("/admin-units/districts/create") }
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
            searchPlaceholder="Search by name, code, or vote code…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/admin-units/districts/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New district
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete district"
        message={
          deleteError ??
          `Delete ${toDelete?.name ?? "this district"}? EPAs, TAs, groups, and dealers attached must be moved first.`
        }
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => { setToDelete(null); setDeleteError(null); }}
      />
    </>
  );
}
