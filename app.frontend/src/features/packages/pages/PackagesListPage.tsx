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
import Inventory2Icon from "@mui/icons-material/esm/Inventory2";
import { useAuth } from "../../../context/AuthContext";
import { deletePackage, listPackages } from "../api";
import { PACKAGE_TYPE_LABELS as TYPE_LABEL, PACKAGE_TYPE_TONES as TYPE_COLOR, describeCovers } from "../types";
import type { PackageRecord, PackageType } from "../types";

export default function PackagesListPage() {
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("packages.update");
  const [rows, setRows] = useState<PackageRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState<PackageRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try { setRows(await listPackages()); } finally { setLoading(false); }
  }, []);

  useEffect(() => { void load(); }, [load]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (pkg) =>
        pkg.name.toLowerCase().includes(q) ||
        (pkg.season?.name ?? "").toLowerCase().includes(q) ||
        pkg.type.toLowerCase().includes(q),
    );
  }, [rows, search]);

  const confirmDelete = async () => {
    if (!toDelete) return;
    setDeleting(true);
    try { await deletePackage(toDelete.id); setToDelete(null); await load(); } finally { setDeleting(false); }
  };

  const columns: GridColDef<PackageRecord>[] = [
    {
      field: "name",
      headerName: "Package",
      flex: 1.4,
      minWidth: 220,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, lineHeight: 1.3 }}>
            {params.row.name}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
            {params.row.season?.name ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "type",
      headerName: "Type",
      width: 200,
      renderCell: (params) => (
        <Chip
          size="small"
          color={TYPE_COLOR[params.value as PackageType]}
          // A combo says what it covers; a single type is its own answer.
          label={
            params.value === "COMBO" && params.row.covers?.length
              ? `Combo · ${describeCovers(params.row.covers)}`
              : TYPE_LABEL[params.value as PackageType]
          }
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "items",
      headerName: "Items",
      width: 90,
      align: "right",
      headerAlign: "right",
      sortable: false,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, fontVariantNumeric: "tabular-nums" }}>
          {params.row.items?.length ?? 0}
        </Typography>
      ),
    },
    {
      field: "is_active",
      headerName: "Status",
      width: 110,
      renderCell: (params) => (
        <Chip
          size="small"
          color={params.value ? "success" : "default"}
          label={params.value ? "Active" : "Hidden"}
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
            { key: "view", label: "View", onClick: () => navigate(`/packages/${params.row.id}`) },
            {
              key: "edit",
              label: "Edit",
              onClick: () => navigate(`/packages/${params.row.id}/edit`),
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
      <PageHeader title="Packages" subtitle="Subsidy bundles (fertilizer, seeds, combos) issued via vouchers." />
      <ResourceTable
        rows={filtered}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        slots={{
          noRowsOverlay: () =>
            search ? (
              <EmptyState
                icon={Inventory2Icon}
                size="compact"
                title="No packages match this search"
                description={`No results for "${search}". Try a different name, season, or type.`}
                primary={{ label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }}
              />
            ) : (
              <EmptyState
                icon={Inventory2Icon}
                title="No packages yet"
                description="Packages bundle the inputs (fertilizer, seeds, combos) that a single voucher entitles a farmer to receive."
                primary={
                  canWrite
                    ? { label: "Create first package", onClick: () => navigate("/packages/create") }
                    : undefined
                }
              />
            ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search by name, season, type…"
            actions={
              canWrite ? (
                <Button
                  variant="contained"
                  size="small"
                  startIcon={<AddIcon sx={{ fontSize: 16 }} />}
                  onClick={() => navigate("/packages/create")}
                  sx={{ fontSize: 12.5 }}
                >
                  New package
                </Button>
              ) : null
            }
          />
        }
      />
      <ConfirmDialog
        open={Boolean(toDelete)}
        title="Delete package"
        message={`Delete ${toDelete?.name ?? "this package"}? Its items will be removed, and existing vouchers issued against it may become invalid.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => setToDelete(null)}
      />
    </>
  );
}
