import { useCallback, useEffect, useState } from "react";
import { Box, Chip, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import type { FilterDef } from "../../../components/resource/FilterChips";
import PlaceFilters, { PLACE_FILTER_LABELS, usePlaceName } from "../../../components/resource/PlaceFilters";
import { ActiveFilters, FilterButton } from "../../../components/resource/TableFilters";
import ExportButton from "../../../components/resource/ExportButton";
import ReceiptLongIcon from "@mui/icons-material/esm/ReceiptLong";
import { exportRedemptionsCsv, pageRedemptions } from "../api";
import VerificationPolicyCard from "../components/VerificationPolicyCard";
import type { RedemptionRecord } from "../types";
import { useAuth } from "../../../context/AuthContext";
import { PACKAGE_TYPE_LABELS } from "../../packages/types";
import { useListUrlState } from "../../../lib/useListUrlState";

const CHANNEL_LABEL: Record<string, string> = { WEB: "Web", USSD: "USSD", APP: "App" };
const TYPE_LABEL: Record<string, string> = PACKAGE_TYPE_LABELS;

const FILTERS: FilterDef[] = [
  {
    key: "channel",
    label: "Channel",
    options: [
      { value: "WEB", label: "Web" },
      { value: "USSD", label: "USSD" },
      { value: "APP", label: "App" },
    ],
  },
];

export default function RedemptionsListPage() {
  const { can } = useAuth();
  const [rows, setRows] = useState<RedemptionRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [loading, setLoading] = useState(true);

  // Search, filters and page live in the address bar, so a record opened
  // and closed, a reload, or a shared link lands on the same rows.
  const { search, setSearch, filters, setFilters, paginationModel, setPaginationModel } = useListUrlState(25);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await pageRedemptions({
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

  const columns: GridColDef<RedemptionRecord>[] = [
    {
      field: "redeemed_at",
      headerName: "Redeemed at",
      width: 170,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {params.value ? new Date(params.value as string).toLocaleString() : "—"}
        </Typography>
      ),
    },
    {
      field: "voucher",
      headerName: "Voucher",
      flex: 1.2,
      minWidth: 200,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, fontFamily: "monospace", lineHeight: 1.3 }}>
            {params.row.voucher?.voucher_code ?? "—"}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
            {TYPE_LABEL[params.row.voucher?.package_type ?? ""] ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "agro_dealer",
      headerName: "Dealer",
      flex: 1.2,
      minWidth: 200,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, lineHeight: 1.3 }}>
            {params.row.agro_dealer?.shop_name ?? "—"}
          </Typography>
          <Typography sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace", lineHeight: 1.3 }}>
            {params.row.agro_dealer?.shop_code ?? "—"}
          </Typography>
        </Box>
      ),
    },
    {
      // One row per input: this column is the transaction itself.
      field: "input_name",
      headerName: "Input",
      flex: 1.2,
      minWidth: 180,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, lineHeight: 1.3 }}>
            {params.row.input_name}{" "}
            <Box component="span" sx={{ fontWeight: 400, color: "text.secondary" }}>
              {params.row.quantity}
              {params.row.unit}
            </Box>
          </Typography>
          <Typography
            sx={{
              fontSize: 11.5,
              color: params.row.completes_voucher ? "success.main" : "text.secondary",
              lineHeight: 1.3,
            }}
          >
            {params.row.completes_voucher ? "Last input — voucher complete" : "Partial collection"}
          </Typography>
        </Box>
      ),
    },
    {
      field: "collected_by",
      headerName: "Collected by",
      flex: 1,
      minWidth: 160,
      sortable: false,
      renderCell: (params) =>
        params.row.collected_by === "GROUP_LEADER" ? (
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography sx={{ fontSize: 13, lineHeight: 1.3 }}>
              {params.row.collector?.full_name ?? "Group leader"}
            </Typography>
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
              {params.row.collector?.office_role
                ? params.row.collector.office_role.charAt(0) + params.row.collector.office_role.slice(1).toLowerCase()
                : "Office bearer"}{" "}
              · on the farmer's behalf
            </Typography>
          </Box>
        ) : (
          <Typography sx={{ fontSize: 13, color: "text.secondary" }}>The farmer</Typography>
        ),
    },
    {
      // The second factor. A null method is not a blank: it says the row
      // predates the rule, because a reader who cannot tell "checked" from
      // "never asked" assumes the first.
      field: "verification",
      headerName: "Verified by",
      flex: 1,
      minWidth: 180,
      sortable: false,
      renderCell: (params) => {
        const v = params.row.verification;
        if (!v) return <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>;
        return (
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography
              sx={{
                fontSize: 13,
                fontWeight: v.overridden ? 700 : 500,
                color: v.overridden ? "warning.dark" : !v.recorded ? "text.disabled" : "text.primary",
                lineHeight: 1.3,
              }}
            >
              {v.summary}
            </Typography>
            {v.note && (
              <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
                {v.note}
              </Typography>
            )}
          </Box>
        );
      },
    },
    {
      field: "redeemed_by",
      headerName: "Confirmed by",
      flex: 1,
      minWidth: 170,
      sortable: false,
      renderCell: (params) => {
        const u = params.row.redeemed_by;
        return u ? (
          <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
            <Typography sx={{ fontSize: 13, fontWeight: 600, lineHeight: 1.3 }}>
              {u.name}
            </Typography>
            <Typography sx={{ fontSize: 11, color: "text.secondary", lineHeight: 1.3 }}>
              {u.email}
            </Typography>
          </Box>
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>
        );
      },
    },
    {
      field: "channel",
      headerName: "Channel",
      width: 110,
      renderCell: (params) => (
        <Chip
          size="small"
          variant="outlined"
          label={CHANNEL_LABEL[params.value as string] ?? params.value}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
  ];

  const placeName = usePlaceName();
  const caption = `${rowCount.toLocaleString()} ${rowCount === 1 ? "redemption" : "redemptions"}`;

  return (
    <>
      <PageHeader title="Redemptions" subtitle="Audit trail of every voucher redemption across the programme." />

      {/* What a counter must prove before it hands anything over. Sits above
          the log because it explains what the "Verified by" column can say. */}
      <VerificationPolicyCard />

      <ResourceTable
        rows={rows}
        columns={columns}
        loading={loading}
        filterBar={
          <ActiveFilters
            filters={FILTERS}
            value={filters}
            onChange={setFilters}
            labels={PLACE_FILTER_LABELS}
            describe={placeName}
            caption={caption}
          />
        }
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
                icon={ReceiptLongIcon}
                size="compact"
                title="No redemptions match the current filters"
                description="Try clearing a filter or adjusting your search."
                primary={{
                  label: "Clear all",
                  onClick: () => { setSearch(""); setFilters({}); },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={ReceiptLongIcon}
                title="No redemptions yet"
                description="Redemptions recorded by agro-dealers will appear here with the voucher, dealer and channel."
              />
            );
          },
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search voucher code or dealer…"
            actions={
              <>
                <FilterButton filters={FILTERS} value={filters} onChange={setFilters} childrenLabel="Member's place">
                  <PlaceFilters value={filters} onChange={setFilters} stacked />
                </FilterButton>
                {can("redemptions.export") && (
                  <ExportButton
                    onExport={() => exportRedemptionsCsv({ search: search.trim() || undefined, ...filters })}
                    successMessage="Redemptions exported. Check your downloads."
                  />
                )}
              </>
            }
          />
        }
      />
    </>
  );
}
