import { useCallback, useEffect, useMemo, useState } from "react";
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
import CalendarMonthIcon from "@mui/icons-material/esm/CalendarMonth";
import { useAuth } from "../../../context/AuthContext";
import { deleteSeason, listSeasons } from "../api";
import type { SeasonRecord } from "../types";

export default function SeasonsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("seasons.update");
  const [rows, setRows] = useState<SeasonRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<SeasonRecord | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setRows(await listSeasons());
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { void load(); }, [load]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter((s) => s.name.toLowerCase().includes(q) || String(s.year).includes(q));
  }, [rows, search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    setDeleteError(null);
    try {
      await deleteSeason(toDelete.id);
      setToDelete(null);
      await load();
    } catch (err: unknown) {
      // The server refuses to delete a season with packages or vouchers and
      // says exactly what is attached. Show that, not a generic failure.
      const data = (err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } })
        ?.response?.data;
      setDeleteError(data?.errors?.season?.[0] ?? data?.message ?? "Could not delete this season.");
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<SeasonRecord>[] = [
    {
      field: "name",
      headerName: "Season",
      flex: 1,
      minWidth: 180,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, lineHeight: 1.3 }}>
            {params.row.name}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
            Year {params.row.year}
          </Typography>
        </Box>
      ),
    },
    {
      field: "is_active",
      headerName: "Status",
      width: 130,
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
      field: "starts_at",
      headerName: "Period",
      flex: 1,
      minWidth: 200,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {params.row.starts_at ?? "—"} → {params.row.ends_at ?? "—"}
        </Typography>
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
            { key: "view", label: "View", onClick: () => navigate(`/seasons/${params.row.id}`) },
            {
              key: "edit",
              label: "Edit",
              onClick: () => navigate(`/seasons/${params.row.id}/edit`),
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
      <PageHeader title="Seasons" subtitle="Programme cycles. Only one season can be active at a time." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        slots={{
          noRowsOverlay: () =>
            search ? (
              <EmptyState
                icon={CalendarMonthIcon}
                size="compact"
                title="No seasons match this search"
                description={`No results for "${search}". Try a different name or year.`}
                primary={{ label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }}
              />
            ) : (
              <EmptyState
                icon={CalendarMonthIcon}
                title="No seasons yet"
                description="A season is a programme cycle (e.g. 2025/26). Create one and mark it active before allocating vouchers."
                primary={
                  canWrite
                    ? { label: "Create first season", onClick: () => navigate("/seasons/create") }
                    : undefined
                }
              />
            ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search seasons…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/seasons/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New season
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete season"
        message={deleteError ?? `Delete ${toDelete?.name ?? "this season"}? Only a season with no packages or vouchers can be deleted — retire a used season by marking it inactive.`}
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
