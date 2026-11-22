import { useCallback, useEffect, useMemo, useState } from "react";
import {
  Autocomplete,
  Box,
  Chip,
  IconButton,
  Stack,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import HistoryIcon from "@mui/icons-material/esm/History";
import OpenInFullIcon from "@mui/icons-material/esm/OpenInFull";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import CancelIcon from "@mui/icons-material/esm/Cancel";
import RouterIcon from "@mui/icons-material/esm/Router";
import KeyIcon from "@mui/icons-material/esm/Key";
import LockIcon from "@mui/icons-material/esm/Lock";
import RefreshIcon from "@mui/icons-material/esm/Refresh";
import ErrorOutlineIcon from "@mui/icons-material/esm/ErrorOutline";
import PageHeader from "../../../components/resource/PageHeader";
import ResourceTable from "../../../components/resource/ResourceTable";
import ListToolbar from "../../../components/resource/ListToolbar";
import EmptyState from "../../../components/resource/EmptyState";
import IdentityCell from "../../../components/resource/IdentityCell";
import ExportButton from "../../../components/resource/ExportButton";
import AuditEventDrawer from "../components/AuditEventDrawer";
import { exportAuditCsv, getAuditStats, listAuditEvents, type AuditListParams, type AuditStats } from "../api";
import { ACTION_LABEL, MODULE_LABEL, MODULE_TONE, ROLE_TONE, actionLabel, roleLabel } from "../labels";
import { useAuth } from "../../../context/AuthContext";
import type { AuditEvent } from "../types";

const MODULES: Array<{ value: string; label: string }> = [
  { value: "auth", label: "Auth" },
  { value: "users", label: "Users" },
  { value: "roles", label: "Roles" },
  { value: "farmers", label: "Farmers" },
  { value: "groups", label: "Groups" },
  { value: "vouchers", label: "Vouchers" },
  { value: "dealers", label: "Dealers" },
  { value: "redemptions", label: "Redemptions" },
  { value: "packages", label: "Packages" },
  { value: "seasons", label: "Seasons" },
  { value: "admin_units", label: "Admin units" },
  { value: "exports", label: "Exports" },
];

const ACTIONS: Array<{ value: string; label: string }> = Object.entries(ACTION_LABEL).map(
  ([value, label]) => ({ value, label }),
);

type RangePreset = "" | "24h" | "7d" | "30d";

const RANGE_PRESETS: Array<{ value: RangePreset; label: string; hours: number | null }> = [
  { value: "", label: "All time", hours: null },
  { value: "24h", label: "Last 24h", hours: 24 },
  { value: "7d", label: "Last 7 days", hours: 24 * 7 },
  { value: "30d", label: "Last 30 days", hours: 24 * 30 },
];

function initials(name: string): string {
  return name
    .split(/\s+/)
    .map((part) => part[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

function relative(iso: string | null): string {
  if (!iso) return "—";
  const d = new Date(iso);
  const diff = (Date.now() - d.getTime()) / 1000;
  if (diff < 60) return "just now";
  if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
  if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
  if (diff < 604800) return `${Math.floor(diff / 86400)}d ago`;
  return d.toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" });
}

function fullTimestamp(iso: string | null): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString();
}

/** `Y-m-d H:i:s` in the user's local time — survives URL encoding cleanly. */
function dbFormatNowMinus(hours: number): string {
  const d = new Date(Date.now() - hours * 3600 * 1000);
  const pad = (n: number) => String(n).padStart(2, "0");
  return (
    `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ` +
    `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`
  );
}

/**
 * Stat strip — TRUE counts across the filtered set, fetched from the server
 * `/v1/audit-events/stats` endpoint so values don't lie when the user pages
 * deeper. Honours every active filter except the local debounce window.
 */
function StatStrip({ values, loading }: { values: AuditStats | null; loading: boolean }) {
  const items: Array<{ label: string; value: number | null; tone: "neutral" | "success" | "error" | "primary" }> = [
    { label: "Total events", value: values?.total ?? null, tone: "neutral" },
    { label: "Successes", value: values?.success ?? null, tone: "success" },
    { label: "Failures", value: values?.failure ?? null, tone: "error" },
    { label: "Distinct actors", value: values?.distinct_actors ?? null, tone: "primary" },
  ];

  return (
    <Box
      sx={{
        display: "grid",
        gridTemplateColumns: { xs: "1fr 1fr", sm: "repeat(4, 1fr)" },
        gap: 1.5,
        mb: 2,
      }}
    >
      {items.map((item) => {
        const accent =
          item.tone === "success" ? "#2e7d32"
          : item.tone === "error" ? "#c62828"
          : item.tone === "primary" ? "primary.main"
          : "text.secondary";
        return (
          <Box
            key={item.label}
            sx={{
              borderRadius: 2,
              border: 1,
              borderColor: "divider",
              bgcolor: "background.paper",
              px: 2,
              py: 1.5,
              borderLeft: 4,
              borderLeftColor: accent,
            }}
          >
            <Typography
              sx={{
                fontSize: 10.5,
                fontWeight: 700,
                letterSpacing: 0.7,
                textTransform: "uppercase",
                color: "text.secondary",
              }}
            >
              {item.label}
            </Typography>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontSize: 24,
                fontWeight: 800,
                color: accent,
                mt: 0.25,
                lineHeight: 1.1,
                fontVariantNumeric: "tabular-nums",
                opacity: loading && item.value === null ? 0.4 : 1,
              }}
            >
              {item.value === null ? "—" : item.value.toLocaleString()}
            </Typography>
          </Box>
        );
      })}
    </Box>
  );
}

/**
 * Comprehensive audit log page — read-only assurance, server-side stat strip,
 * filter band (range presets · module · outcome · exact action), rich table,
 * and a full-detail inspector drawer. Mirrors the 10-point stakeholder spec:
 *  1 timestamp   2 actor + role + ID
 *  3 action label    4 affected record + reference
 *  5 field-level diff (drawer)
 *  6 IP + UA + session (drawer)
 *  7 module          8 success/failure chip + failure-reason surface
 *  9 session ID      10 explicit read-only assurance + no mutation controls
 */
export default function AuditLogPage() {
  const { can } = useAuth();
  const canExport = can("audit.export");

  const [rows, setRows] = useState<AuditEvent[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [moduleFilter, setModuleFilter] = useState("");
  const [outcomeFilter, setOutcomeFilter] = useState("");
  const [actionFilter, setActionFilter] = useState<string>("");
  const [rangePreset, setRangePreset] = useState<RangePreset>("");
  const [searchInput, setSearchInput] = useState("");
  const [searchDebounced, setSearchDebounced] = useState("");

  const [stats, setStats] = useState<AuditStats | null>(null);
  const [statsLoading, setStatsLoading] = useState(false);

  const [inspecting, setInspecting] = useState<AuditEvent | null>(null);

  // Reset the page synchronously when filters change AND we're not already on
  // page 0 — without this guard, the effect would always re-create the
  // paginationModel reference, triggering a second `load()` per filter click.
  const resetToFirstPage = useCallback(() => {
    setPaginationModel((p) => (p.page === 0 ? p : { ...p, page: 0 }));
  }, []);

  // Debounce the free-text search input. The page hits the backend, so
  // every keystroke would otherwise fire a request.
  useEffect(() => {
    const handle = window.setTimeout(() => setSearchDebounced(searchInput.trim()), 250);
    return () => window.clearTimeout(handle);
  }, [searchInput]);

  // Whenever any filter dimension flips, snap pagination back to page 1.
  useEffect(() => {
    resetToFirstPage();
  }, [moduleFilter, outcomeFilter, actionFilter, rangePreset, searchDebounced, resetToFirstPage]);

  const queryParams = useMemo<AuditListParams>(() => {
    const preset = RANGE_PRESETS.find((r) => r.value === rangePreset);
    return {
      module: moduleFilter || undefined,
      outcome: outcomeFilter || undefined,
      action: actionFilter || undefined,
      search: searchDebounced || undefined,
      created_from: preset?.hours ? dbFormatNowMinus(preset.hours) : undefined,
    };
  }, [moduleFilter, outcomeFilter, actionFilter, rangePreset, searchDebounced]);

  const load = useCallback(async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const res = await listAuditEvents({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        ...queryParams,
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } catch {
      setLoadError("Unable to load the audit trail. Please retry.");
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, queryParams]);

  const loadStats = useCallback(async () => {
    setStatsLoading(true);
    try {
      const s = await getAuditStats(queryParams);
      setStats(s);
    } catch {
      // Soft failure — the page still renders fine without stats.
      setStats(null);
    } finally {
      setStatsLoading(false);
    }
  }, [queryParams]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { void loadStats(); }, [loadStats]);

  const clearAll = () => {
    setModuleFilter("");
    setOutcomeFilter("");
    setActionFilter("");
    setRangePreset("");
    setSearchInput("");
  };
  const hasAny =
    Boolean(moduleFilter) ||
    Boolean(outcomeFilter) ||
    Boolean(actionFilter) ||
    Boolean(rangePreset) ||
    searchInput.trim() !== "";

  const columns: GridColDef<AuditEvent>[] = [
    {
      field: "created_at",
      headerName: "When",
      width: 150,
      sortable: false,
      renderCell: (params) => (
        <Tooltip title={fullTimestamp(params.row.created_at)} placement="top-start">
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography sx={{ fontSize: 13, fontWeight: 600 }}>
              {relative(params.row.created_at)}
            </Typography>
            <Typography sx={{ fontSize: 11, color: "text.disabled" }}>
              {params.row.created_at
                ? new Date(params.row.created_at).toLocaleTimeString(undefined, {
                    hour: "2-digit",
                    minute: "2-digit",
                  })
                : ""}
            </Typography>
          </Box>
        </Tooltip>
      ),
    },
    {
      field: "actor",
      headerName: "Actor",
      flex: 1.1,
      minWidth: 220,
      sortable: false,
      renderCell: (params) =>
        params.row.actor ? (
          <IdentityCell
            initials={initials(params.row.actor.name)}
            primary={
              <Stack direction="row" gap={0.5} alignItems="center">
                <span>{params.row.actor.name}</span>
                {params.row.actor.role && (
                  <Tooltip title={`Role: ${roleLabel(params.row.actor.role)}`}>
                    <Chip
                      size="small"
                      label={roleLabel(params.row.actor.role)}
                      sx={{
                        height: 16,
                        fontSize: 9.5,
                        fontWeight: 700,
                        letterSpacing: 0.4,
                        ml: 0.25,
                        bgcolor: ROLE_TONE[params.row.actor.role]?.bg ?? "action.hover",
                        color: ROLE_TONE[params.row.actor.role]?.fg ?? "text.secondary",
                        border: 1,
                        borderColor: ROLE_TONE[params.row.actor.role]?.border ?? "divider",
                        "& .MuiChip-label": { px: 0.625 },
                      }}
                    />
                  </Tooltip>
                )}
              </Stack>
            }
            secondary={params.row.actor.email ?? params.row.actor.id}
            monoSecondary={!params.row.actor.email}
          />
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled", fontStyle: "italic" }}>
            system
          </Typography>
        ),
    },
    {
      field: "action",
      headerName: "Activity",
      flex: 1.2,
      minWidth: 230,
      sortable: false,
      renderCell: (params) => {
        const failed = params.row.outcome === "failure";
        const tone = params.row.module ? MODULE_TONE[params.row.module] : null;
        return (
          <Box sx={{ lineHeight: 1.3, py: 0.25, minWidth: 0 }}>
            <Stack direction="row" gap={0.5} alignItems="center" sx={{ minWidth: 0 }}>
              <Typography
                sx={{
                  fontSize: 13,
                  fontWeight: 600,
                  color: failed ? "error.main" : "text.primary",
                  overflow: "hidden",
                  textOverflow: "ellipsis",
                  whiteSpace: "nowrap",
                }}
              >
                {actionLabel(params.row.action)}
              </Typography>
              {failed && (
                <Tooltip title="Failed">
                  <ErrorOutlineIcon sx={{ fontSize: 14, color: "error.main" }} aria-label="failed" />
                </Tooltip>
              )}
            </Stack>
            <Stack direction="row" gap={0.5} alignItems="center" sx={{ mt: 0.25 }}>
              {params.row.module && (
                <Chip
                  size="small"
                  label={MODULE_LABEL[params.row.module] ?? params.row.module}
                  sx={{
                    height: 18,
                    fontSize: 10,
                    fontWeight: 600,
                    bgcolor: tone?.bg ?? "action.hover",
                    color: tone?.fg ?? "text.secondary",
                    border: 1,
                    borderColor: tone?.border ?? "divider",
                    "& .MuiChip-label": { px: 0.75 },
                  }}
                />
              )}
              <Typography sx={{ fontSize: 10.5, color: "text.disabled", fontFamily: "monospace" }}>
                {params.row.action}
              </Typography>
            </Stack>
          </Box>
        );
      },
    },
    {
      field: "subject",
      headerName: "Affected record",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) =>
        params.row.subject_label || params.row.subject_id ? (
          <Box sx={{ lineHeight: 1.3, py: 0.25, minWidth: 0 }}>
            <Typography
              sx={{
                fontSize: 13,
                fontWeight: 600,
                overflow: "hidden",
                textOverflow: "ellipsis",
                whiteSpace: "nowrap",
              }}
            >
              {params.row.subject_label ?? "—"}
            </Typography>
            <Tooltip title={params.row.subject_id ?? ""}>
              <Typography
                sx={{
                  fontSize: 10.5,
                  color: "text.disabled",
                  fontFamily: "monospace",
                  overflow: "hidden",
                  textOverflow: "ellipsis",
                  whiteSpace: "nowrap",
                }}
              >
                {params.row.subject_type ?? ""}{" "}
                {params.row.subject_id ? `${params.row.subject_id.slice(0, 8)}…` : ""}
              </Typography>
            </Tooltip>
          </Box>
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>
        ),
    },
    {
      field: "source",
      headerName: "Source",
      width: 180,
      sortable: false,
      renderCell: (params) => (
        <Stack spacing={0.25} sx={{ py: 0.25, lineHeight: 1.3 }}>
          <Tooltip title="Source IP">
            <Stack direction="row" gap={0.5} alignItems="center">
              <RouterIcon sx={{ fontSize: 12, color: "text.disabled" }} aria-label="IP" />
              <Typography sx={{ fontSize: 11.5, fontFamily: "monospace" }}>
                {params.row.ip ?? "—"}
              </Typography>
            </Stack>
          </Tooltip>
          {params.row.session_id && (
            <Tooltip title={`Session: ${params.row.session_id}`}>
              <Stack direction="row" gap={0.5} alignItems="center">
                <KeyIcon sx={{ fontSize: 11, color: "text.disabled" }} aria-label="session" />
                <Typography
                  sx={{
                    fontSize: 10.5,
                    color: "text.disabled",
                    fontFamily: "monospace",
                    overflow: "hidden",
                    textOverflow: "ellipsis",
                    whiteSpace: "nowrap",
                    maxWidth: 140,
                  }}
                >
                  {params.row.session_id}
                </Typography>
              </Stack>
            </Tooltip>
          )}
        </Stack>
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 60,
      sortable: false,
      filterable: false,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <Tooltip title="Inspect event">
          <IconButton
            size="small"
            onClick={(e) => { e.stopPropagation(); setInspecting(params.row); }}
            aria-label="Inspect event"
          >
            <OpenInFullIcon sx={{ fontSize: 16 }} />
          </IconButton>
        </Tooltip>
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Audit log"
        subtitle="All significant actions across the programme: who performed each action, when, on which record, and from where. Select a row to view the full record."
        actions={
          canExport ? (
            <ExportButton
              onExport={() => exportAuditCsv(queryParams)}
              successMessage="Audit trail exported. Check your downloads."
            />
          ) : null
        }
      />

      <Stack direction="row" gap={0.75} alignItems="center" sx={{ mb: 1.5 }}>
        <LockIcon sx={{ fontSize: 13, color: "text.disabled" }} />
        <Typography sx={{ fontSize: 11.5, fontStyle: "italic", color: "text.disabled" }}>
          Read-only record — entries cannot be edited or deleted.
        </Typography>
      </Stack>

      <StatStrip values={stats} loading={statsLoading} />

      {/* Filter band — collapse modules into an Autocomplete so the page
          isn't 80px of chips above the table. Outcome stays as chips. */}
      <Box
        sx={{
          mb: 1.5,
          px: 2,
          py: 1.25,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
          display: "flex",
          flexWrap: "wrap",
          alignItems: "center",
          gap: 1.5,
        }}
      >
        <Stack direction="row" alignItems="center" gap={0.75}>
          <Typography
            sx={{
              fontSize: 10.5,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.disabled",
              mr: 0.25,
            }}
          >
            Range
          </Typography>
          {RANGE_PRESETS.map((r) => {
            const active = rangePreset === r.value;
            return (
              <Chip
                key={r.value || "all-time"}
                size="small"
                label={r.label}
                onClick={() => setRangePreset(r.value)}
                sx={{
                  fontSize: 11.5,
                  height: 24,
                  fontWeight: 600,
                  cursor: "pointer",
                  bgcolor: active ? "primary.main" : "background.paper",
                  color: active ? "primary.contrastText" : "text.secondary",
                  border: 1,
                  borderColor: active ? "primary.main" : "divider",
                  "&:hover": {
                    bgcolor: active ? "primary.dark" : "rgba(0,110,182,0.06)",
                  },
                }}
              />
            );
          })}
        </Stack>

        <Autocomplete
          size="small"
          options={MODULES}
          getOptionLabel={(o) => o.label}
          value={MODULES.find((m) => m.value === moduleFilter) ?? null}
          onChange={(_, opt) => setModuleFilter(opt?.value ?? "")}
          sx={{ width: 200, bgcolor: "background.paper" }}
          isOptionEqualToValue={(o, v) => o.value === v.value}
          renderOption={(props, opt) => {
            const tone = MODULE_TONE[opt.value];
            return (
              <Box component="li" {...props} key={opt.value}>
                <Box
                  sx={{
                    width: 8,
                    height: 8,
                    borderRadius: "50%",
                    bgcolor: tone?.fg ?? "text.disabled",
                    mr: 1,
                  }}
                />
                {opt.label}
              </Box>
            );
          }}
          renderInput={(params) => <TextField {...params} placeholder="Module" hiddenLabel />}
        />

        <Stack direction="row" alignItems="center" gap={0.75}>
          <Typography
            sx={{
              fontSize: 10.5,
              fontWeight: 700,
              letterSpacing: 0.6,
              textTransform: "uppercase",
              color: "text.disabled",
              mr: 0.25,
            }}
          >
            Outcome
          </Typography>
          {(
            [
              { value: "success", label: "Success", icon: CheckCircleIcon, accent: "#2e7d32" },
              { value: "failure", label: "Failure", icon: CancelIcon, accent: "#c62828" },
            ] as const
          ).map(({ value, label, icon: IconCmp, accent }) => {
            const active = outcomeFilter === value;
            return (
              <Chip
                key={value}
                size="small"
                icon={<IconCmp sx={{ fontSize: 14, color: active ? "inherit" : accent }} />}
                label={label}
                onClick={() => setOutcomeFilter(active ? "" : value)}
                sx={{
                  fontSize: 11.5,
                  height: 24,
                  fontWeight: 600,
                  cursor: "pointer",
                  bgcolor: active ? accent : "background.paper",
                  color: active ? "#fff" : "text.secondary",
                  border: 1,
                  borderColor: active ? accent : "divider",
                  "& .MuiChip-icon": { color: active ? "#fff" : accent },
                  "&:hover": { bgcolor: active ? accent : "rgba(0,110,182,0.04)" },
                }}
              />
            );
          })}
        </Stack>

        {hasAny && (
          <Box sx={{ ml: "auto" }}>
            <Chip
              size="small"
              icon={<RefreshIcon sx={{ fontSize: 14 }} />}
              label="Clear filters"
              variant="outlined"
              onClick={clearAll}
              sx={{
                fontSize: 11.5,
                height: 24,
                color: "text.secondary",
                cursor: "pointer",
              }}
            />
          </Box>
        )}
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
        pageSizeOptions={[25, 50, 100]}
        onRowClick={(params) => setInspecting(params.row)}
        sx={{
          "& .MuiDataGrid-row": { cursor: "pointer" },
        }}
        slots={{
          noRowsOverlay: () => {
            if (loadError) {
              return (
                <EmptyState
                  icon={ErrorOutlineIcon}
                  size="compact"
                  title="Unable to load the audit trail"
                  description={loadError}
                  primary={{ label: "Retry", onClick: () => void load(), variant: "outlined" }}
                />
              );
            }
            return (
              <EmptyState
                icon={HistoryIcon}
                size="compact"
                title={hasAny ? "No events match the current filters" : "No activity yet"}
                description={
                  hasAny
                    ? "Try clearing a filter or widening the time range."
                    : "Actions such as sign-ins, farmer registrations, voucher allocations and role changes will be recorded here."
                }
                primary={hasAny ? { label: "Clear filters", onClick: clearAll, variant: "outlined" } : undefined}
              />
            );
          },
        }}
        toolbar={
          <ListToolbar
            search={searchInput}
            onSearchChange={setSearchInput}
            searchPlaceholder="Search actor, subject, IP, action…"
            actions={
              <Autocomplete
                size="small"
                options={ACTIONS}
                getOptionLabel={(o) => o.label}
                value={ACTIONS.find((a) => a.value === actionFilter) ?? null}
                onChange={(_, opt) => setActionFilter(opt?.value ?? "")}
                sx={{ width: 280, bgcolor: "background.paper" }}
                isOptionEqualToValue={(o, v) => o.value === v.value}
                renderInput={(params) => (
                  <TextField {...params} placeholder="Filter by exact action" hiddenLabel />
                )}
              />
            }
          />
        }
      />

      <AuditEventDrawer event={inspecting} onClose={() => setInspecting(null)} />
    </>
  );
}
