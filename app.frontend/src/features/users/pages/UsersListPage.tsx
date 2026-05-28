import { useCallback, useEffect, useMemo, useState } from "react";
import { Button, Chip, IconButton, Stack, Tooltip } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import VisibilityIcon from "@mui/icons-material/esm/Visibility";
import EditIcon from "@mui/icons-material/esm/Edit";
import DeleteIcon from "@mui/icons-material/esm/Delete";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import { deleteUser, listUsers } from "../api";
import type { UserRecord } from "../types";

export default function UsersListPage() {
  const navigate = useNavigate();
  const [rows, setRows] = useState<UserRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<UserRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setRows(await listUsers());
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const filtered = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (!query) return rows;
    return rows.filter(
      (user) =>
        user.name.toLowerCase().includes(query) ||
        user.email.toLowerCase().includes(query) ||
        (user.role ?? "").toLowerCase().includes(query),
    );
  }, [rows, search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      await deleteUser(toDelete.id);
      setToDelete(null);
      await load();
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<UserRecord>[] = [
    { field: "name", headerName: "Name", flex: 1, minWidth: 160 },
    { field: "email", headerName: "Email", flex: 1, minWidth: 220 },
    {
      field: "role",
      headerName: "Role",
      width: 150,
      renderCell: (params) =>
        params.value ? (
          <Chip size="small" label={params.value} sx={{ textTransform: "capitalize" }} />
        ) : (
          "—"
        ),
    },
    {
      field: "actions",
      headerName: "",
      width: 140,
      sortable: false,
      filterable: false,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <Stack direction="row" spacing={0.5}>
          <Tooltip title="View">
            <IconButton size="small" onClick={() => navigate(`/users/${params.row.id}`)}>
              <VisibilityIcon fontSize="small" />
            </IconButton>
          </Tooltip>
          <Tooltip title="Edit">
            <IconButton size="small" onClick={() => navigate(`/users/${params.row.id}/edit`)}>
              <EditIcon fontSize="small" />
            </IconButton>
          </Tooltip>
          <Tooltip title="Delete">
            <IconButton size="small" color="error" onClick={() => setToDelete(params.row)}>
              <DeleteIcon fontSize="small" />
            </IconButton>
          </Tooltip>
        </Stack>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="Users" subtitle="Manage system users and their roles." />
      <ListToolbar
        search={search}
        onSearchChange={setSearch}
        searchPlaceholder="Search users…"
        actions={
          <Button variant="contained" startIcon={<AddIcon />} onClick={() => navigate("/users/create")}>
            New user
          </Button>
        }
      />
      <ResourceTable rows={filtered} columns={columns} loading={loading} getRowId={(row) => row.id} />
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
