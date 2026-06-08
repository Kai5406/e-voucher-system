import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Button, Chip, Stack, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import PersonIcon from "@mui/icons-material/esm/Person";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import FilterChips, { type FilterDef } from "../../../components/resource/FilterChips";
import IdentityCell from "../../../components/resource/IdentityCell";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { deleteUser, listRoles, pageUsers } from "../api";
import type { UserRecord } from "../types";

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((part) => part[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

export default function UsersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("users.update");

  const [rows, setRows] = useState<UserRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);

  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<Record<string, string>>({});
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [availableRoles, setAvailableRoles] = useState<string[]>([]);

  const [toDelete, setToDelete] = useState<UserRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    listRoles().then(setAvailableRoles).catch(() => setAvailableRoles([]));
  }, []);

  const filterDefs: FilterDef[] = useMemo(() => {
    if (availableRoles.length === 0) return [];
    return [
      {
        key: "role",
        label: "Role",
        options: availableRoles.map((r) => ({
          value: r,
          label: r.charAt(0).toUpperCase() + r.slice(1),
        })),
      },
    ];
  }, [availableRoles]);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageUsers({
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

  useEffect(() => {
    setPaginationModel((p) => ({ ...p, page: 0 }));
  }, [search, filters]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      await deleteUser(toDelete.id);
      toast.success("User deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch {
      toast.error("Delete failed.");
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<UserRecord>[] = [
    {
      field: "name",
      headerName: "User",
      flex: 1.4,
      minWidth: 240,
      renderCell: (params) => (
        <IdentityCell
          initials={initials(params.row.name)}
          primary={params.row.name}
          secondary={params.row.email}
          monoSecondary={false}
        />
      ),
    },
    {
      field: "roles",
      headerName: "Roles",
      flex: 0.9,
      minWidth: 180,
      sortable: false,
      renderCell: (params) => {
        const roles = (params.row.roles ?? []) as string[];
        if (roles.length === 0) {
          return <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>;
        }
        return (
          <Stack direction="row" sx={{ flexWrap: "wrap", gap: 0.5 }}>
            {roles.map((role) => (
              <Chip
                key={role}
                size="small"
                label={role}
                sx={{ textTransform: "capitalize", fontSize: 11, height: 22, fontWeight: 600 }}
              />
            ))}
          </Stack>
        );
      },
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
            { key: "view", label: "View", onClick: () => navigate(`/users/${params.row.id}`) },
            {
              key: "edit",
              label: "Edit",
              onClick: () => navigate(`/users/${params.row.id}/edit`),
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

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "user" : "users"}`;

  return (
    <>
      <PageHeader title="Users" subtitle="Manage system users and their roles." />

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
        <FilterChips filters={filterDefs} value={filters} onChange={setFilters} caption={caption} />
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
                icon={PersonIcon}
                size="compact"
                title="No users match the current filters"
                description="Try clearing a filter or adjusting your search."
                primary={{
                  label: "Clear all",
                  onClick: () => { setSearch(""); setFilters({}); },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={PersonIcon}
                title="No users yet"
                description="Create users and assign them one or more roles. Their effective permissions are the union of every role they hold."
                primary={
                  canWrite
                    ? { label: "Create first user", onClick: () => navigate("/users/create") }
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
            searchPlaceholder="Search by name or email…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/users/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New user
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete user"
        message={`Delete ${toDelete?.name ?? "this user"}? This action cannot be undone.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
