import { useCallback, useEffect, useState } from "react";
import { Box, Button, Chip, Tooltip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import FilterChips, { type FilterDef } from "../../../components/resource/FilterChips";
import IdentityCell from "../../../components/resource/IdentityCell";
import ExportButton from "../../../components/resource/ExportButton";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { deleteGroup, exportGroupsCsv, pageGroups } from "../api";
import { GROUP_TYPE_LABELS, OFFICE_ROLE_LABEL, OFFICE_ROLE_ORDER } from "../types";
import type { GroupRecord, GroupType } from "../types";
import { useListUrlState } from "../../../lib/useListUrlState";

const FILTERS: FilterDef[] = [
  {
    key: "type",
    label: "Type",
    options: [
      { value: "CLUB", label: GROUP_TYPE_LABELS.CLUB },
      { value: "COOP", label: GROUP_TYPE_LABELS.COOP },
      { value: "ASSOCIATION", label: GROUP_TYPE_LABELS.ASSOCIATION },
    ],
  },
  {
    key: "status",
    label: "Status",
    options: [
      { value: "ACTIVE", label: "Active" },
      { value: "SUSPENDED", label: "Suspended" },
    ],
  },
];

export default function GroupsListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("groups.update");
  const canCreate = can("groups.create");
  const canDelete = can("groups.delete");

  const [rows, setRows] = useState<GroupRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);

  // Search, filters and page live in the address bar, so a record opened
  // and closed, a reload, or a shared link lands on the same rows.
  const { search, setSearch, filters, setFilters, paginationModel, setPaginationModel } = useListUrlState(25);

  const [toDelete, setToDelete] = useState<GroupRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageGroups({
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

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      await deleteGroup(toDelete.id);
      toast.success("Group deleted.", { description: toDelete.name });
      setToDelete(null);
      await load();
    } catch {
      toast.error("Unable to delete the group.");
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
          label={GROUP_TYPE_LABELS[params.value as GroupType] ?? params.value}
          variant="outlined"
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "district",
      headerName: "District",
      width: 150,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13, color: "text.primary", lineHeight: 1.3 }}>
            {params.row.district?.name ?? "—"}
          </Typography>
          {params.row.district && (
            <Typography
              sx={{
                fontSize: 11, color: "text.secondary",
                fontFamily: "monospace", lineHeight: 1.3, mt: 0.125,
              }}
            >
              {params.row.district.code} · vote {params.row.district.vote_code}
            </Typography>
          )}
        </Box>
      ),
    },
    {
      field: "epa",
      headerName: "EPA",
      width: 140,
      valueGetter: (_value, row) => row.epa?.name ?? "—",
    },
    {
      field: "validation_status",
      headerName: "Validation",
      width: 110,
      renderCell: (params) => (
        <Chip
          size="small"
          label={params.value === "VALIDATED" ? "Validated" : "Pending"}
          color={params.value === "VALIDATED" ? "primary" : "warning"}
          variant={params.value === "VALIDATED" ? "filled" : "outlined"}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "farmers_count",
      headerName: "Members",
      width: 120,
      align: "right",
      headerAlign: "right",
      sortable: false,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, fontVariantNumeric: "tabular-nums", whiteSpace: "nowrap" }}>
          <Box component="span" sx={{ fontWeight: 600 }}>{params.row.farmers_count ?? 0}</Box>
          {params.row.max_members !== null && (
            <Box component="span" sx={{ color: "text.disabled" }}> / {params.row.max_members}</Box>
          )}
        </Typography>
      ),
    },
    {
      field: "leadership",
      headerName: "Leadership",
      width: 130,
      sortable: false,
      renderCell: (params) => {
        const missing = params.row.leadership_missing ?? [];
        const held = OFFICE_ROLE_ORDER.length - missing.length;
        return (
          <Tooltip
            title={
              missing.length === 0
                ? "Chairperson, secretary and treasurer all designated"
                : `No ${missing.map((r) => OFFICE_ROLE_LABEL[r].toLowerCase()).join(" or ")} yet`
            }
          >
            <Chip
              size="small"
              label={`${held} / ${OFFICE_ROLE_ORDER.length}`}
              color={missing.length === 0 ? "success" : held === 0 ? "default" : "warning"}
              variant={missing.length === 0 ? "filled" : "outlined"}
              sx={{ fontSize: 11, height: 22, fontVariantNumeric: "tabular-nums" }}
            />
          </Tooltip>
        );
      },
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
            { key: "view", label: "View", to: `/groups/${params.row.id}` },
            {
              key: "edit",
              label: "Edit",
              to: `/groups/${params.row.id}/edit`,
              hidden: !canWrite,
            },
            {
              key: "delete",
              label: "Delete",
              tone: "danger",
              onClick: () => setToDelete(params.row),
              hidden: !canDelete,
            },
          ]}
        />
      ),
    },
  ];

  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "group" : "groups"}`;

  return (
    <>
      <PageHeader title="Groups" subtitle="Farmer clubs and cooperatives registered in the programme." />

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
        <FilterChips filters={FILTERS} value={filters} onChange={setFilters} caption={caption} />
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
                icon={GroupsIcon}
                size="compact"
                title="No groups match the current filters"
                description="Try clearing a filter or adjusting your search."
                primary={{
                  label: "Clear all",
                  onClick: () => { setSearch(""); setFilters({}); },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={GroupsIcon}
                title="No farmer groups yet"
                description="Farmers are registered through their groups. Register clubs and cooperatives before adding their members."
                primary={
                  canCreate
                    ? { label: "Register first group", onClick: () => navigate("/groups/create") }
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
            searchPlaceholder="Search by name, code, district, leader…"
            actions={
              <>
                {can("groups.export") && (
                  <ExportButton
                    onExport={() => exportGroupsCsv({ search: search.trim() || undefined, ...filters })}
                    successMessage="Groups exported. Check your downloads."
                  />
                )}
                {canCreate && (
                  <Button
                    variant="contained"
                    size="small"
                    startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                    onClick={() => navigate("/groups/create")}
                    sx={{ fontSize: 12.5 }}
                  >
                    New group
                  </Button>
                )}
              </>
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
