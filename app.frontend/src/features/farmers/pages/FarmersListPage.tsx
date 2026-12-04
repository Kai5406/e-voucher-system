import { useCallback, useEffect, useMemo, useState } from "react";
import { Box, Button, Chip, MenuItem, Stack, TextField, Typography } from "@mui/material";
import { type GridColDef, type GridRowSelectionModel } from "@mui/x-data-grid";
import AddIcon from "@mui/icons-material/esm/Add";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import DeleteIcon from "@mui/icons-material/esm/Delete";
import CloseIcon from "@mui/icons-material/esm/Close";
import { Link as RouterLink, useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import EmptyState from "../../../components/resource/EmptyState";
import FilterChips, { type FilterDef } from "../../../components/resource/FilterChips";
import PlaceFilters from "../../../components/resource/PlaceFilters";
import FarmerAvatar from "../components/FarmerAvatar";
import ExportButton from "../../../components/resource/ExportButton";
import PersonIcon from "@mui/icons-material/esm/Person";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import {
  bulkDeleteFarmers,
  bulkValidateFarmers,
  deleteFarmer,
  exportFarmersCsv,
  pageFarmers,
} from "../api";
import type { AllocationStatus, FarmerRecord, ValidationStatus } from "../types";
import { useListUrlState } from "../../../lib/useListUrlState";

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((part) => part[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

const VALIDATION_LABEL: Record<ValidationStatus, string> = {
  PENDING: "Pending",
  VALIDATED: "Validated",
  REJECTED: "Rejected",
  DEREGISTERED: "Deregistered",
};

const VALIDATION_COLOR: Record<ValidationStatus, "default" | "success" | "info" | "error"> = {
  // PMU, November 2026: pending blue, validated green, rejected red.
  PENDING: "info",
  VALIDATED: "success",
  REJECTED: "error",
  DEREGISTERED: "default",
};

const ALLOCATION_LABEL: Record<AllocationStatus, string> = {
  FULL: "Full",
  PARTIAL: "Partial",
  NONE: "None",
};

const ALLOCATION_COLOR: Record<AllocationStatus, "default" | "primary" | "warning"> = {
  FULL: "primary",
  PARTIAL: "warning",
  NONE: "default",
};

const FILTERS: FilterDef[] = [
  {
    key: "validation_status",
    label: "Validation",
    options: [
      { value: "PENDING", label: "Pending" },
      { value: "VALIDATED", label: "Validated" },
      { value: "REJECTED", label: "Rejected" },
      { value: "DEREGISTERED", label: "Deregistered" },
    ],
  },
  {
    key: "gender",
    label: "Gender",
    options: [
      { value: "M", label: "Male" },
      { value: "F", label: "Female" },
    ],
  },
  // SAPP's decision list: people verified in the field who are not on the
  // PMU list. They were captured anyway; somebody here decides about them.
  {
    key: "on_list",
    label: "PMU list",
    options: [
      { value: "yes", label: "On the list" },
      { value: "to_check", label: "To check" },
      { value: "not_on", label: "Not on the list" },
    ],
  },
  {
    key: "fingers",
    label: "Fingerprints",
    options: [
      { value: "pending", label: "Still needed" },
      { value: "none", label: "None taken" },
    ],
  },
  {
    key: "recapture",
    label: "Recapture",
    options: [
      { value: "open", label: "Allowed, not done yet" },
      { value: "done", label: "Recaptured" },
      { value: "field", label: "Started in the field" },
      { value: "web", label: "Edited on the web" },
    ],
  },
];

function WhenCell({ at }: { at: string | null }) {
  if (!at) return <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>;
  const d = new Date(at);
  return (
    <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
      <Typography sx={{ fontSize: 13, lineHeight: 1.3 }}>
        {d.toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" })}
      </Typography>
      <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
        {d.toLocaleTimeString(undefined, { hour: "2-digit", minute: "2-digit" })}
      </Typography>
    </Box>
  );
}

/** "3 of 3" in green, a shortfall in amber, none at all in red. */
function FingersCell({ have, need }: { have: number; need: number }) {
  const color = have === 0 ? "error" : have < need ? "warning" : "success";
  return (
    <Chip
      size="small"
      color={color}
      variant={have >= need ? "filled" : "outlined"}
      label={have === 0 ? "None" : `${have} of ${need}`}
      sx={{ fontSize: 11, height: 22 }}
    />
  );
}

/**
 * Where the person stands against PMU's list. On the list links to the line;
 * the other two link to the page that resolves this one person.
 */
function RosterCell({ farmer }: { farmer: FarmerRecord }) {
  const status = farmer.roster_status;
  if (!status) return null;

  if (status === "ON_LIST") {
    return (
      <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
        <Chip
          size="small"
          color="success"
          label="On the list"
          clickable
          component={RouterLink}
          to={`/roster/${farmer.roster_entry?.id}`}
          sx={{ fontSize: 11, height: 22 }}
        />
        {farmer.roster_entry?.serial && (
          <Typography sx={{ fontSize: 11, color: "text.secondary", fontFamily: "monospace", mt: 0.25 }}>
            {farmer.roster_entry.serial}
          </Typography>
        )}
      </Box>
    );
  }

  return (
    <Chip
      size="small"
      color={status === "TO_CHECK" ? "warning" : "default"}
      variant="outlined"
      label={status === "TO_CHECK" ? "To check · resolve" : "Not on the list"}
      clickable
      component={RouterLink}
      to={`/matching/${farmer.id}`}
      sx={{ fontSize: 11, height: 22 }}
    />
  );
}

export default function FarmersListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const toast = useToast();
  const canWrite = can("farmers.update");
  const canCreate = can("farmers.create");
  const canDelete = can("farmers.delete");
  const canValidate = can("farmers.validate");
  const canSeePhoto = can("farmers.view_photo");
  const canSeeList = can("roster.view");
  const canEnrol = can("farmers.enrol_biometrics");
  const canRecapture = can("farmers.recapture_biometrics");

  const [rows, setRows] = useState<FarmerRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);

  // Search, filters and page live in the address bar, so a record opened
  // and closed, a reload, or a shared link lands on the same rows.
  const { search, setSearch, filters, setFilters, paginationModel, setPaginationModel } = useListUrlState(25);

  const [toDelete, setToDelete] = useState<FarmerRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const [selection, setSelection] = useState<GridRowSelectionModel>([]);
  const [bulkStatus, setBulkStatus] = useState<ValidationStatus | "">("");
  const [bulkBusy, setBulkBusy] = useState(false);
  const [bulkDeleteOpen, setBulkDeleteOpen] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageFarmers({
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

  useEffect(() => {
    void load();
  }, [load]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try {
      await deleteFarmer(toDelete.id);
      toast.success("Farmer deleted.", { description: toDelete.full_name });
      setToDelete(null);
      await load();
    } finally {
      setDeleting(false);
    }
  };

  const selectionIds = useMemo(() => selection.map(String), [selection]);

  const runBulkValidate = async () => {
    if (!bulkStatus || selectionIds.length === 0) return;
    setBulkBusy(true);
    try {
      const res = await bulkValidateFarmers({ farmer_ids: selectionIds, status: bulkStatus });
      toast.success(`Updated ${res.updated} farmer${res.updated === 1 ? "" : "s"}.`, {
        description: `Status set to ${VALIDATION_LABEL[bulkStatus]}.`,
      });
      setSelection([]);
      setBulkStatus("");
      await load();
    } catch {
      toast.error("Bulk update failed.");
    } finally {
      setBulkBusy(false);
    }
  };

  const runBulkDelete = async () => {
    if (selectionIds.length === 0) return;
    setBulkBusy(true);
    try {
      const res = await bulkDeleteFarmers(selectionIds);
      toast.success(`Deleted ${res.deleted} farmer${res.deleted === 1 ? "" : "s"}.`);
      setSelection([]);
      setBulkDeleteOpen(false);
      await load();
    } catch {
      toast.error("Bulk delete failed.");
    } finally {
      setBulkBusy(false);
    }
  };

  const columns: GridColDef<FarmerRecord>[] = [
    {
      field: "full_name",
      headerName: "Farmer",
      flex: 1.4,
      minWidth: 240,
      renderCell: (params) => (
        <Stack direction="row" spacing={1.25} alignItems="flex-start" sx={{ minWidth: 0, width: "100%", py: 0.25 }}>
          <FarmerAvatar
            farmerId={params.row.id}
            initials={initials(params.row.full_name)}
            hasPhoto={params.row.has_photo}
            canSeePhoto={canSeePhoto}
          />
          <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
            <Typography noWrap sx={{ fontSize: 13.5, fontWeight: 600, lineHeight: 1.3 }}>
              {params.row.full_name}
            </Typography>
            <Typography noWrap sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace", lineHeight: 1.3 }}>
              {params.row.farmer_code}
              {params.row.has_photo ? "" : " · no photo"}
              {(params.row.recapture_count ?? 0) > 0 ? " · recaptured" : ""}
              {params.row.edited_on_web ? " · edited" : ""}
            </Typography>
          </Box>
        </Stack>
      ),
    },
    {
      field: "national_id",
      headerName: "National ID",
      width: 120,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, fontFamily: "monospace" }}>{params.row.national_id || "—"}</Typography>
      ),
    },
    {
      field: "phone",
      headerName: "Phone",
      width: 125,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, fontFamily: "monospace" }}>{params.row.phone || "—"}</Typography>
      ),
    },
    {
      field: "roster_status",
      headerName: "PMU list",
      width: 175,
      sortable: false,
      renderCell: (params) => <RosterCell farmer={params.row} />,
    },
    {
      field: "fingerprint_count",
      headerName: "Fingerprints",
      width: 115,
      sortable: false,
      renderCell: (params) => (
        <FingersCell have={params.row.fingerprint_count ?? 0} need={params.row.fingerprints_required ?? 3} />
      ),
    },
    {
      field: "group",
      headerName: "Group",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) =>
        params.row.group ? (
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography sx={{ fontSize: 13.5, color: "text.primary", lineHeight: 1.3 }}>
              {params.row.group.name}
            </Typography>
            <Typography
              sx={{
                fontSize: 11.5,
                color: "text.secondary",
                fontFamily: "monospace",
                lineHeight: 1.3,
                mt: 0.125,
              }}
            >
              {params.row.group.group_code}
            </Typography>
          </Box>
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>
        ),
    },
    {
      field: "validation_status",
      headerName: "Validation",
      width: 130,
      renderCell: (params) => (
        <Chip
          size="small"
          label={VALIDATION_LABEL[params.value as ValidationStatus]}
          color={VALIDATION_COLOR[params.value as ValidationStatus]}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "allocation_status",
      headerName: "Allocation",
      width: 120,
      sortable: false,
      renderCell: (params) => {
        const value = (params.value ?? "NONE") as AllocationStatus;
        return (
          <Chip
            size="small"
            label={ALLOCATION_LABEL[value]}
            color={ALLOCATION_COLOR[value]}
            variant={value === "NONE" ? "outlined" : "filled"}
            sx={{ fontSize: 11, height: 22 }}
          />
        );
      },
    },
    { field: "age", headerName: "Age", width: 70, align: "right", headerAlign: "right" },
    {
      field: "created_at",
      headerName: "Created",
      width: 140,
      renderCell: (params) => <WhenCell at={params.row.created_at} />,
    },
    {
      field: "updated_at",
      headerName: "Updated",
      width: 140,
      renderCell: (params) => <WhenCell at={params.row.updated_at} />,
    },
    {
      field: "actions",
      headerName: "",
      // Room for five links: View · Fingers · Resolve · Edit · Delete.
      width: 310,
      sortable: false,
      filterable: false,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <RowActions
          actions={[
            { key: "view", label: "View", to: `/farmers/${params.row.id}` },
            {
              key: "fingers",
              label: "Fingers",
              to: `/farmers/${params.row.id}/fingerprints`,
              // Shown where fingers are missing; a recapture is the admin's.
              hidden:
                !canEnrol ||
                ((params.row.fingerprint_count ?? 0) >= (params.row.fingerprints_required ?? 3) && !canRecapture),
            },
            {
              key: "resolve",
              label: "Resolve",
              to: `/matching/${params.row.id}`,
              hidden: !canSeeList || params.row.roster_status === "ON_LIST",
            },
            {
              key: "edit",
              label: "Edit",
              to: `/farmers/${params.row.id}/edit`,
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

  const hasSelection = selectionIds.length > 0;
  const allowBulk = canDelete || canValidate;
  const filteredCaption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "farmer" : "farmers"}`;

  return (
    <>
      <PageHeader title="Farmers" subtitle="Beneficiaries verified under farmer groups." />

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
        <FilterChips
          filters={FILTERS}
          value={filters}
          onChange={setFilters}
          caption={filteredCaption}
        />
        <PlaceFilters value={filters} onChange={setFilters} />
      </Box>

      {hasSelection && allowBulk && (
        <Box
          sx={{
            mb: 1.5,
            px: 2,
            py: 1.25,
            borderRadius: 2,
            border: 1,
            borderColor: "primary.light",
            bgcolor: "rgba(0,110,182,0.06)",
            display: "flex",
            alignItems: "center",
            gap: 1.5,
            flexWrap: "wrap",
          }}
        >
          <Typography sx={{ fontSize: 13, fontWeight: 700, color: "primary.dark", flexShrink: 0 }}>
            {selectionIds.length} selected
          </Typography>

          {canValidate && (
            <Stack direction="row" alignItems="center" gap={1}>
              <TextField
                select
                size="small"
                value={bulkStatus}
                onChange={(e) => setBulkStatus(e.target.value as ValidationStatus | "")}
                hiddenLabel
                placeholder="Set status…"
                sx={{ minWidth: 160, bgcolor: "background.paper" }}
                SelectProps={{ displayEmpty: true }}
              >
                <MenuItem value="" disabled>
                  <Box component="span" sx={{ color: "text.disabled" }}>Set status…</Box>
                </MenuItem>
                <MenuItem value="VALIDATED">Validate</MenuItem>
                <MenuItem value="REJECTED">Reject</MenuItem>
                <MenuItem value="DEREGISTERED">Deregister</MenuItem>
                <MenuItem value="PENDING">Reset to pending</MenuItem>
              </TextField>
              <Button
                size="small"
                variant="contained"
                color="primary"
                startIcon={<CheckCircleIcon sx={{ fontSize: 16 }} />}
                disabled={!bulkStatus || bulkBusy}
                onClick={() => void runBulkValidate()}
              >
                Apply
              </Button>
            </Stack>
          )}

          {canDelete && (
            <Button
              size="small"
              variant="outlined"
              color="error"
              startIcon={<DeleteIcon sx={{ fontSize: 16 }} />}
              disabled={bulkBusy}
              onClick={() => setBulkDeleteOpen(true)}
              sx={{ bgcolor: "background.paper" }}
            >
              Delete selected
            </Button>
          )}

          <Box sx={{ flex: 1 }} />

          <Button
            size="small"
            color="inherit"
            startIcon={<CloseIcon sx={{ fontSize: 14 }} />}
            disabled={bulkBusy}
            onClick={() => setSelection([])}
          >
            Clear selection
          </Button>
        </Box>
      )}

      <ResourceTable
        rows={rows}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        checkboxSelection={allowBulk}
        rowSelectionModel={selection}
        onRowSelectionModelChange={setSelection}
        keepNonExistentRowsSelected
        paginationMode="server"
        rowCount={rowCount}
        paginationModel={paginationModel}
        onPaginationModelChange={setPaginationModel}
        pageSizeOptions={[10, 25, 50, 100]}
        slots={{
          noRowsOverlay: () => {
            const hasActiveFilters = search || Object.keys(filters).length > 0;
            return hasActiveFilters ? (
              <EmptyState
                icon={PersonIcon}
                size="compact"
                title="No beneficiaries match the current filters"
                description="Clear a filter or adjust the search."
                primary={{
                  label: "Clear all",
                  onClick: () => {
                    setSearch("");
                    setFilters({});
                  },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={PersonIcon}
                title="No beneficiaries verified yet"
                description="Beneficiaries belong to farmer groups. Add the first beneficiary to begin building the register."
                primary={
                  canCreate
                    ? { label: "Add first beneficiary", onClick: () => navigate("/farmers/create") }
                    : undefined
                }
                secondary={
                  canWrite ? { label: "Manage groups", onClick: () => navigate("/groups") } : undefined
                }
              />
            );
          },
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search by name, national ID, code, phone, group…"
            actions={
              <>
                {can("farmers.export") && (
                  <ExportButton
                    onExport={() => exportFarmersCsv({ search: search.trim() || undefined, ...filters })}
                    successMessage="Farmers exported. The file is in your downloads folder."
                  />
                )}
                {canCreate && (
                  <Button
                    variant="contained"
                    size="small"
                    startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                    onClick={() => navigate("/farmers/create")}
                    sx={{ fontSize: 12.5 }}
                  >
                    New farmer
                  </Button>
                )}
              </>
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete farmer"
        message={`Delete ${toDelete?.full_name ?? "this farmer"}? Vouchers linked to them may be affected.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
      <ConfirmDialog
        open={bulkDeleteOpen}
        title={`Delete ${selectionIds.length} farmer${selectionIds.length === 1 ? "" : "s"}?`}
        message="This cannot be undone. Vouchers linked to any of them may be affected."
        confirmLabel="Delete"
        loading={bulkBusy}
        onConfirm={runBulkDelete}
        onClose={() => setBulkDeleteOpen(false)}
      />
    </>
  );
}
