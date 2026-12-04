import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Button, Chip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import BusinessIcon from "@mui/icons-material/esm/Business";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import { useAuth } from "../../../context/AuthContext";
import { deleteSupplier, listSuppliers } from "../api";
import type { SupplierRecord } from "../types";

export default function SuppliersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("dealers.update");
  const [rows, setRows] = useState<SupplierRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<SupplierRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setRows(await listSuppliers());
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter((s) => s.name.toLowerCase().includes(q) || s.code.toLowerCase().includes(q));
  }, [rows, search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteSupplier(toDelete.id);
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      const data = (err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } })
        ?.response?.data;
      setDeleteError(data?.errors?.supplier?.[0] ?? data?.message ?? "Could not delete this agro-dealer.");
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<SupplierRecord>[] = [
    {
      field: "name",
      headerName: "Agro-dealer",
      flex: 1,
      minWidth: 240,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, lineHeight: 1.3 }}>{params.row.name}</Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>{params.row.code}</Typography>
        </Box>
      ),
    },
    {
      field: "selling_points_count",
      headerName: "Selling points",
      width: 140,
      renderCell: (params) => <Typography sx={{ fontSize: 13 }}>{params.value ?? 0}</Typography>,
    },
    {
      field: "is_active",
      headerName: "Status",
      width: 120,
      renderCell: (params) => (
        <Chip
          size="small"
          color={params.value ? "success" : "default"}
          label={params.value ? "Active" : "Inactive"}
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
            { key: "view", label: "View", to: `/suppliers/${params.row.id}` },
            { key: "edit", label: "Edit", to: `/suppliers/${params.row.id}/edit`, hidden: !canWrite },
            { key: "delete", label: "Delete", tone: "danger", onClick: () => setToDelete(params.row), hidden: !canWrite },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Agro-dealers"
        subtitle="The companies that give out inputs. Each one has selling points, and each point has a Dealer user."
      />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        slots={{
          noRowsOverlay: () =>
            search ? (
              <EmptyState
                icon={BusinessIcon}
                size="compact"
                title="No agro-dealers match this search"
                description={`No results for "${search}".`}
                primary={{ label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }}
              />
            ) : (
              <EmptyState
                icon={BusinessIcon}
                title="No agro-dealers yet"
                description="Add the company (for example SFFRFM), then pick its selling points."
                primary={canWrite ? { label: "Add agro-dealer", onClick: () => navigate("/suppliers/create") } : undefined}
              />
            ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search agro-dealers…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/suppliers/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New agro-dealer
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete agro-dealer"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this agro-dealer"}? Its selling points stay. One with redemptions cannot be deleted; mark it inactive instead.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => {
          setToDelete(null);
          setDeleteError(null);
        }}
      />
    </>
  );
}
