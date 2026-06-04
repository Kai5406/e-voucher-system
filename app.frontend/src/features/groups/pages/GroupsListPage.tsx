import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Button, Chip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import IdentityCell from "../../../components/resource/IdentityCell";
import { useAuth } from "../../../context/AuthContext";
import { deleteGroup, listGroups } from "../api";
import type { GroupRecord } from "../types";

export default function GroupsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("groups.update");
  const [rows, setRows] = useState<GroupRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<GroupRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setRows(await listGroups());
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
      (group) =>
        group.name.toLowerCase().includes(query) ||
        group.group_code.toLowerCase().includes(query) ||
        group.district.toLowerCase().includes(query) ||
        group.epa.toLowerCase().includes(query),
    );
  }, [rows, search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      await deleteGroup(toDelete.id);
      setToDelete(null);
      await load();
    } finally {
      setDeleting(false);
    }
  };

  const columns: GridColDef<GroupRecord>[] = [
    {
      field: "name",
      headerName: "Group",
      flex: 1.4,
      minWidth: 240,
      renderCell: (params) => (
        <IdentityCell
          icon={GroupsIcon}
          shape="square"
          primary={params.row.name}
          secondary={params.row.group_code}
        />
      ),
    },
    {
      field: "type",
      headerName: "Type",
      width: 110,
      renderCell: (params) => (
        <Chip
          size="small"
          label={params.value === "COOP" ? "Cooperative" : "Club"}
          variant="outlined"
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    { field: "district", headerName: "District", width: 130 },
    { field: "epa", headerName: "EPA", width: 130 },
    {
      field: "farmers_count",
      headerName: "Members",
      width: 120,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, fontVariantNumeric: "tabular-nums", whiteSpace: "nowrap" }}>
          <Box component="span" sx={{ fontWeight: 600 }}>{params.row.farmers_count ?? 0}</Box>
          <Box component="span" sx={{ color: "text.disabled" }}> / {params.row.max_members}</Box>
        </Typography>
      ),
    },
    {
      field: "status",
      headerName: "Status",
      width: 120,
      renderCell: (params) => (
        <Chip
          size="small"
          label={params.value === "ACTIVE" ? "Active" : "Suspended"}
          color={params.value === "ACTIVE" ? "success" : "default"}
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
            { key: "view", label: "View", onClick: () => navigate(`/groups/${params.row.id}`) },
            {
              key: "edit",
              label: "Edit",
              onClick: () => navigate(`/groups/${params.row.id}/edit`),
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
      <PageHeader title="Groups" subtitle="Farmer clubs and cooperatives registered in the programme." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search by name, code, district…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/groups/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New group
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete group"
        message={`Delete ${toDelete?.name ?? "this group"}? Farmers and vouchers linked to it may be affected.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
