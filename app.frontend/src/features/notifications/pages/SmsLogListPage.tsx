import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Box, Chip, Typography } from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import TextsmsIcon from "@mui/icons-material/esm/Textsms";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import ExportButton from "../../../components/resource/ExportButton";
import RowActions from "../../../components/resource/RowActions";
import CountStrip, { type CountItem } from "../components/CountStrip";
import { DeliveryStatusChip } from "../components/StatusChips";
import PinDisplaySwitch from "../components/PinDisplaySwitch";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { exportSmsLogsCsv, getSmsLogStats, pageSmsLogs, resendSmsLog } from "../api";
import type { SmsDeliveryState, SmsLogRecord, SmsLogStats } from "../types";

const STATUS_TILES: { key: SmsDeliveryState; label: string; tone: CountItem["tone"] }[] = [
  { key: "PENDING", label: "Pending", tone: "default" },
  { key: "SENT", label: "Sent", tone: "info" },
  { key: "DELIVERED", label: "Delivered", tone: "success" },
  { key: "UNDELIVERED", label: "Undelivered", tone: "warning" },
  { key: "FAILED", label: "Failed", tone: "error" },
  { key: "REJECTED", label: "Rejected", tone: "error" },
  { key: "EXPIRED", label: "Expired", tone: "warning" },
];

/** Statuses the backend will accept a resend for. */
const FAILURE_STATES: SmsDeliveryState[] = ["UNDELIVERED", "FAILED", "REJECTED", "EXPIRED"];

export default function SmsLogListPage() {
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const [rows, setRows] = useState<SmsLogRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [stats, setStats] = useState<SmsLogStats | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);

  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string | null>(null);
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const filters = useMemo(
    () => ({ search: search.trim() || undefined, delivery_status: status ?? undefined }),
    [search, status],
  );

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [page, counts] = await Promise.all([
        pageSmsLogs({
          page: paginationModel.page + 1,
          per_page: paginationModel.pageSize,
          ...filters,
        }),
        getSmsLogStats({ search: filters.search }),
      ]);
      setRows(page.data);
      setRowCount(page.meta.total);
      setStats(counts);
    } finally {
      setLoading(false);
    }
  }, [paginationModel.page, paginationModel.pageSize, filters]);

  useEffect(() => {
    void load();
  }, [load]);

  useEffect(() => {
    setPaginationModel((p) => ({ ...p, page: 0 }));
  }, [search, status]);

  const resend = async (row: SmsLogRecord) => {
    setBusy(true);
    try {
      toast.success(await resendSmsLog(row.id));
      await load();
    } catch {
      toast.error("Unable to queue a resend for this message.");
    } finally {
      setBusy(false);
    }
  };

  const tiles: CountItem[] = stats
    ? [
        {
          key: "__rate",
          label: "Delivery rate",
          // Null means nothing has been sent — showing 0% would read as total
          // failure rather than "no data".
          value: stats.delivery_rate === null ? "—" : `${stats.delivery_rate}%`,
          tone: "success",
          hint: `${stats.total.toLocaleString()} messages`,
        },
        ...STATUS_TILES.map((tile) => ({
          key: tile.key,
          label: tile.label,
          value: stats.by_status[tile.key] ?? 0,
          tone: tile.tone,
        })),
      ]
    : [];

  const columns: GridColDef<SmsLogRecord>[] = [
    {
      field: "created_at",
      headerName: "Sent",
      width: 160,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {new Date(params.value as string).toLocaleString()}
        </Typography>
      ),
    },
    {
      field: "recipient",
      headerName: "Recipient",
      flex: 1,
      minWidth: 190,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13, fontFamily: "monospace", lineHeight: 1.3 }}>
            {params.row.recipient}
          </Typography>
          {params.row.farmer && (
            <Typography sx={{ fontSize: 11.5, color: "text.secondary", lineHeight: 1.3 }}>
              {params.row.farmer.full_name} · {params.row.farmer.farmer_code}
            </Typography>
          )}
        </Box>
      ),
    },
    {
      field: "message",
      headerName: "Message",
      flex: 1.6,
      minWidth: 240,
      sortable: false,
      renderCell: (params) => (
        <Typography
          title={params.row.message}
          sx={{
            fontSize: 12.5,
            color: "text.secondary",
            overflow: "hidden",
            textOverflow: "ellipsis",
            whiteSpace: "nowrap",
          }}
        >
          {params.row.message}
        </Typography>
      ),
    },
    {
      field: "template_code",
      headerName: "Trigger",
      width: 150,
      renderCell: (params) =>
        params.value ? (
          <Chip
            size="small"
            variant="outlined"
            label={params.value as string}
            sx={{ fontSize: 10.5, height: 21 }}
          />
        ) : (
          <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>
        ),
    },
    {
      field: "delivery_status",
      headerName: "Delivery",
      width: 130,
      renderCell: (params) => (
        <DeliveryStatusChip
          status={params.row.delivery_status}
          label={params.row.delivery_status_label}
        />
      ),
    },
    {
      field: "cost",
      headerName: "Cost",
      width: 110,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {params.row.cost ?? "—"}
        </Typography>
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 140,
      sortable: false,
      filterable: false,
      renderCell: (params) => (
        <RowActions
          actions={[
            {
              key: "view",
              label: "View",
              to: `/notifications/sms-log/${params.row.id}`,
            },
            {
              // Only failures. Re-sending a DELIVERED redemption alert would
              // tell a beneficiary their voucher was redeemed twice.
              key: "resend",
              label: "Resend",
              hidden:
                !can("notifications.resend") ||
                !params.row.delivery_status ||
                !FAILURE_STATES.includes(params.row.delivery_status),
              disabled: busy,
              onClick: () => void resend(params.row),
            },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="SMS delivery log"
        subtitle="Carrier delivery status for every message sent, confirming whether beneficiaries are being reached."
      />

      <PinDisplaySwitch />

      <CountStrip
        items={tiles}
        active={status}
        onSelect={(key) => setStatus(key === "__rate" ? null : key)}
      />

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
        onRowClick={(params) => navigate(`/notifications/sms-log/${params.id}`)}
        sx={{ "& .MuiDataGrid-row": { cursor: "pointer" } }}
        slots={{
          noRowsOverlay: () => {
            const filtered = Boolean(search || status);
            return filtered ? (
              <EmptyState
                icon={TextsmsIcon}
                size="compact"
                title="No messages match the current filters"
                description="Select a different delivery status or clear the search."
                primary={{
                  label: "Clear all",
                  onClick: () => {
                    setSearch("");
                    setStatus(null);
                  },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={TextsmsIcon}
                title="No messages sent yet"
                description="Each SMS sent and its carrier delivery response will be recorded here once vouchers are issued."
              />
            );
          },
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search number, farmer, voucher or text…"
            actions={
              can("notifications.export") ? (
                <ExportButton
                  onExport={() => exportSmsLogsCsv(filters)}
                  successMessage="SMS log exported. Check your downloads."
                />
              ) : undefined
            }
          />
        }
      />
    </>
  );
}
