import { useCallback, useEffect, useMemo, useState } from "react";
import { Button, Chip, Stack, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import IdentityCell from "../../../components/resource/IdentityCell";
import { useAuth } from "../../../context/AuthContext";
import { deleteUser, listUsers } from "../api";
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
  const canWrite = can("users.update");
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
        (user.roles ?? []).some((role) => role.toLowerCase().includes(query)),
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

  return (
    <>
      <PageHeader title="Users" subtitle="Manage system users and their roles." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search users…"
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
