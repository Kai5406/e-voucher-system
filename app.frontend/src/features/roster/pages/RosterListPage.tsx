import { useCallback, useEffect, useState } from "react";
import {
  Box,
  Button,
  Chip,
  LinearProgress,
  Paper,
  Stack,
  Tooltip,
  Typography,
} from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import FactCheckIcon from "@mui/icons-material/esm/FactCheck";
import UploadFileIcon from "@mui/icons-material/esm/UploadFile";
import WarningAmberIcon from "@mui/icons-material/esm/WarningAmber";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import type { FilterDef } from "../../../components/resource/FilterChips";
import PlaceFilters, { PLACE_FILTER_LABELS, usePlaceName } from "../../../components/resource/PlaceFilters";
import { ActiveFilters, FilterButton } from "../../../components/resource/TableFilters";
import ExportButton from "../../../components/resource/ExportButton";
import { Link as RouterLink, useSearchParams } from "react-router-dom";
import { useAuth } from "../../../context/AuthContext";
import { exportRosterCsv, getRosterEntry, getRosterProgress, pageRoster } from "../api";
import {
  MATCH_STATE_COLOURS,
  type RosterEntry,
  type RosterProgress,
} from "../types";
import ImportRosterDialog from "../components/ImportRosterDialog";
import RosterRowDialog from "../components/RosterRowDialog";
import { useListUrlState } from "../../../lib/useListUrlState";

const FILTERS: FilterDef[] = [
  {
    key: "match_state",
    label: "Verified?",
    options: [
      { value: "UNMATCHED", label: "Not verified" },
      { value: "MATCHED", label: "Verified" },
      { value: "DISCARDED", label: "Excluded" },
    ],
  },
  {
    key: "needs_attention",
    label: "Data problems",
    options: [{ value: "1", label: "Needs attention" }],
  },
];

/**
 * PMU's beneficiary list, and the cleaning worklist on top of it.
 *
 * The screen answers two different questions and keeps them apart, because
 * running them together is how a programme loses track of who is missing:
 *
 *  - **Marry-up**: has this listed person been enrolled yet? "Not yet found"
 *    is where every row starts and a valid place for one to end, so it is
 *    shown in neutral grey rather than red.
 *  - **Data problems**: is the row itself usable — a readable national ID, a
 *    section that resolved? PMU's file has 430 blank IDs, 614 of the wrong
 *    length and 65 shared by two people, all typed by hand. Those rows need
 *    somebody to go and ask, which is a different job from enrolling.
 *
 * Source values are shown exactly as PMU sent them. Seeing the typo is what
 * settles a doubtful row.
 */
export default function RosterListPage() {
  const { can } = useAuth();
  const [rows, setRows] = useState<RosterEntry[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [progress, setProgress] = useState<RosterProgress | null>(null);

  // Search, filters and page live in the address bar, so a record opened
  // and closed, a reload, or a shared link lands on the same rows.
  const { search, setSearch, filters, setFilters, paginationModel, setPaginationModel } = useListUrlState(25);

  const placeName = usePlaceName();
  const [importOpen, setImportOpen] = useState(false);
  const [openRow, setOpenRow] = useState<RosterEntry | null>(null);

  // `?entry=<id>` opens one line straight away: the farmers list links here.
  const [searchParams, setSearchParams] = useSearchParams();
  const linkedEntry = searchParams.get("entry");
  useEffect(() => {
    if (!linkedEntry) return;
    getRosterEntry(linkedEntry)
      .then(setOpenRow)
      .catch(() => undefined);
  }, [linkedEntry]);
  const closeRow = () => {
    setOpenRow(null);
    if (linkedEntry) {
      // Only the link's own key: the filters and page stay in the address.
      setSearchParams(
        (previous) => {
          const next = new URLSearchParams(previous);
          next.delete("entry");
          return next;
        },
        { replace: true },
      );
    }
  };

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const { needs_attention, ...rest } = filters;
      const res = await pageRoster({
        page: paginationModel.page + 1,
        per_page: paginationModel.pageSize,
        search: search.trim() || undefined,
        ...rest,
        ...(needs_attention === "1" ? { needs_attention: 1 as const } : {}),
      });
      setRows(res.data);
      setRowCount(res.meta.total);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, search, filters]);

  const loadProgress = useCallback(async () => {
    setProgress(await getRosterProgress());
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  useEffect(() => {
    void loadProgress();
  }, [loadProgress]);

  const refresh = useCallback(async () => {
    await Promise.all([load(), loadProgress()]);
  }, [load, loadProgress]);

  const columns: GridColDef<RosterEntry>[] = [
    {
      field: "serial",
      headerName: "FO / serial",
      width: 150,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography
            sx={{ fontSize: 13, fontWeight: 600, fontFamily: "monospace" }}
          >
            {params.row.fo_code ?? "—"}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
            {params.row.serial ?? "no serial"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "name",
      headerName: "Name (as listed)",
      flex: 1.3,
      minWidth: 210,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
            {params.row.name ?? (
              <Box component="span" sx={{ color: "warning.main" }}>
                (no name listed)
              </Box>
            )}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary" }}>
            {params.row.gender ?? "—"} · {params.row.section_name ?? "no section"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "national_id",
      headerName: "National ID",
      width: 150,
      sortable: false,
      renderCell: (params) => {
        const id = params.row.national_id;
        // Shown as sent, warts and all. A tidied value would hide the very
        // thing that decides whether the card in somebody's hand matches.
        if (!id) {
          return (
            <Chip
              size="small"
              label="none given"
              color="warning"
              variant="outlined"
              sx={{ fontSize: 11 }}
            />
          );
        }
        return (
          <Tooltip
            title={
              params.row.national_id_well_formed
                ? ""
                : "Not 8 letters or numbers. Verify against the National ID card."
            }
          >
            <Typography
              sx={{
                fontSize: 13,
                fontFamily: "monospace",
                color: params.row.national_id_well_formed
                  ? "text.primary"
                  : "warning.main",
              }}
            >
              {id}
            </Typography>
          </Tooltip>
        );
      },
    },
    {
      field: "placed",
      headerName: "Location",
      width: 170,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 12.5 }}>
            {params.row.epa_name ?? "—"}
          </Typography>
          <Typography
            sx={{
              fontSize: 11.5,
              color: params.row.placed ? "text.secondary" : "warning.main",
            }}
          >
            {params.row.placed ? params.row.district_name : "Not resolved"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "match_state",
      headerName: "Verified?",
      width: 170,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Chip
            size="small"
            label={params.row.match_state_label}
            color={MATCH_STATE_COLOURS[params.row.match_state]}
            variant={params.row.match_state === "MATCHED" ? "filled" : "outlined"}
            sx={{ fontSize: 11 }}
          />
          {params.row.farmer && (
            <Typography sx={{ fontSize: 11, color: "text.secondary", mt: 0.25 }}>
              {params.row.farmer.farmer_code ?? params.row.farmer.full_name}
            </Typography>
          )}
        </Box>
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 90,
      sortable: false,
      renderCell: (params) => (
        // A real link: ctrl-click opens the line in a new tab.
        <Button size="small" component={RouterLink} to={`/roster/${params.row.id}`}>
          Open
        </Button>
      ),
    },
  ];

  return (
    <Box>
      <PageHeader
        title="Beneficiary list"
        subtitle="The official PMU beneficiary list and verification progress."
        actions={
          // Loading PMU's list is an HQ job; the server refuses anybody else.
          can("roster.import") ? (
            <Button
              variant="contained"
              startIcon={<UploadFileIcon />}
              onClick={() => setImportOpen(true)}
            >
              Import beneficiary list
            </Button>
          ) : undefined
        }
      />

      {progress && <ProgressStrip progress={progress} />}

      <ResourceTable<RosterEntry>
        filterBar={
          <ActiveFilters
            filters={FILTERS}
            value={filters}
            onChange={setFilters}
            labels={PLACE_FILTER_LABELS}
            describe={placeName}
            caption={`${rowCount.toLocaleString()} rows`}
          />
        }
        rows={rows}
        columns={columns}
        getRowId={(row) => row.id}
        loading={loading}
        rowCount={rowCount}
        paginationMode="server"
        paginationModel={paginationModel}
        onPaginationModelChange={setPaginationModel}
        pageSizeOptions={[25, 50, 100]}
        disableRowSelectionOnClick
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Name, national ID, serial or FO…"
            actions={
              <>
                <FilterButton filters={FILTERS} value={filters} onChange={setFilters} childrenLabel="Place">
                  <PlaceFilters value={filters} onChange={setFilters} foParam="source_fo_code" stacked />
                </FilterButton>
                {can("roster.export") && (
                <ExportButton
                  onExport={() => {
                    const { needs_attention, ...rest } = filters;
                    return exportRosterCsv({
                      search: search.trim() || undefined,
                      ...rest,
                      ...(needs_attention === "1" ? { needs_attention: 1 as const } : {}),
                    });
                  }}
                  successMessage="Beneficiary list exported. Check your downloads."
                />
                )}
              </>
            }
          />
        }
        slots={{
          noRowsOverlay: () => (
            <EmptyState
              icon={FactCheckIcon}
              title={
                rowCount === 0 && !search && Object.keys(filters).length === 0
                  ? "No beneficiary list loaded yet"
                  : "No matching records"
              }
              description={
                rowCount === 0 && !search && Object.keys(filters).length === 0
                  ? "Import the PMU beneficiary spreadsheet. Run a dry run first: it reports exactly what an import would do and then rolls back all changes."
                  : "Adjust the search or clear the filters."
              }
            />
          ),
        }}
      />

      <ImportRosterDialog
        open={importOpen}
        onClose={() => setImportOpen(false)}
        onFinished={refresh}
      />

      <RosterRowDialog
        entry={openRow}
        onClose={closeRow}
        onChanged={refresh}
      />
    </Box>
  );
}

/**
 * How much of PMU's list has been found.
 *
 * Deliberately two numbers, not one. "Found" is progress; "needs attention"
 * is work. A single percentage would let a programme look 95% done while 625
 * beneficiaries have a national ID nobody can read.
 */
function ProgressStrip({ progress }: { progress: RosterProgress }) {
  const done = progress.matched + progress.discarded;
  const percent = progress.total === 0 ? 0 : (done / progress.total) * 100;

  return (
    <Paper variant="outlined" sx={{ p: 2, mb: 2 }}>
      <Stack
        direction={{ xs: "column", sm: "row" }}
        spacing={3}
        sx={{ mb: 1.5 }}
        divider={<Box sx={{ borderLeft: "1px solid", borderColor: "divider" }} />}
      >
        <Figure label="On PMU list" value={progress.total} />
        <Figure label="Verified" value={progress.matched} tone="success.main" />
        <Figure label="Not verified" value={progress.unmatched} />
        <Figure label="Excluded" value={progress.discarded} />
        <Figure
          label="No usable national ID"
          value={progress.no_usable_national_id}
          tone={progress.no_usable_national_id > 0 ? "warning.main" : undefined}
          icon={progress.no_usable_national_id > 0}
        />
      </Stack>

      <LinearProgress
        variant="determinate"
        value={percent}
        sx={{ height: 6, borderRadius: 3 }}
      />
      <Typography sx={{ fontSize: 11.5, color: "text.secondary", mt: 0.75 }}>
        {done.toLocaleString()} of {progress.total.toLocaleString()} resolved.
        {progress.unmatched > 0 &&
          " A beneficiary who is not yet verified has not been enrolled; this is not an error."}
      </Typography>
    </Paper>
  );
}

function Figure({
  label,
  value,
  tone,
  icon,
}: {
  label: string;
  value: number;
  tone?: string;
  icon?: boolean;
}) {
  return (
    <Box>
      <Typography
        sx={{ fontSize: 11, color: "text.secondary", textTransform: "uppercase", letterSpacing: 0.4 }}
      >
        {label}
      </Typography>
      <Stack direction="row" spacing={0.5} alignItems="center">
        {icon && <WarningAmberIcon sx={{ fontSize: 16, color: "warning.main" }} />}
        <Typography
          sx={{ fontSize: 20, fontWeight: 700, color: tone ?? "text.primary" }}
        >
          {value.toLocaleString()}
        </Typography>
      </Stack>
    </Box>
  );
}
