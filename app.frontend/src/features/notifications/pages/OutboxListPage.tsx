import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Alert, Box, Button, Chip, Stack, Typography } from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import OutboxIcon from "@mui/icons-material/esm/Outbox";
import RestartAltIcon from "@mui/icons-material/esm/RestartAlt";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import ExportButton from "../../../components/resource/ExportButton";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import RowActions from "../../../components/resource/RowActions";
import CountStrip, { type CountItem } from "../components/CountStrip";
import { ChannelChip, OutboxStateChip } from "../components/StatusChips";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import {
  cancelOutboxMessage,
  exportOutboxCsv,
  getOutboxStats,
  pageOutbox,
  resendOutboxMessage,
  retryAllFailed,
  retryOutboxMessage,
} from "../api";
import type { OutboxMessageRecord, OutboxState, OutboxStats } from "../types";

const STATE_TILES: { key: OutboxState; label: string; tone: CountItem["tone"] }[] = [
  { key: "PENDING", label: "Pending", tone: "default" },
  { key: "SENDING", label: "Sending", tone: "info" },
  { key: "SENT", label: "Sent", tone: "info" },
  { key: "FAILED", label: "Failed", tone: "warning" },
  { key: "EXHAUSTED", label: "Exhausted", tone: "error" },
  { key: "UNREACHABLE", label: "Unreachable", tone: "error" },
  { key: "CANCELLED", label: "Cancelled", tone: "default" },
  // Last, and amber rather than red: the system made this call on purpose.
  // It earns a tile because the count is the honest answer to "has SMS been
  // off?", which nothing else on this page states.
  { key: "STALE", label: "Expired before sending", tone: "warning" },
];

function when(value: string | null): string {
  return value ? new Date(value).toLocaleString() : "—";
}

export default function OutboxListPage() {
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const [rows, setRows] = useState<OutboxMessageRecord[]>([]);
  const [rowCount, setRowCount] = useState(0);
  const [stats, setStats] = useState<OutboxStats | null>(null);
  const [loading, setLoading] = useState(true);

  const [search, setSearch] = useState("");
  const [state, setState] = useState<string | null>(null);
  const [paginationModel, setPaginationModel] = useState({ page: 0, pageSize: 25 });

  const [cancelling, setCancelling] = useState<OutboxMessageRecord | null>(null);
  const [busy, setBusy] = useState(false);

  const filters = useMemo(
    () => ({ search: search.trim() || undefined, state: state ?? undefined }),
    [search, state],
  );

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [page, counts] = await Promise.all([
        pageOutbox({
          page: paginationModel.page + 1,
          per_page: paginationModel.pageSize,
          ...filters,
        }),
        // Counts ignore the state filter — a strip that only ever showed the
        // selected tile's number would make the other states unreachable.
        getOutboxStats({ search: filters.search }),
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
  }, [search, state]);

  /** Wraps a row action so every one of them toasts and refreshes identically. */
  const run = async (action: () => Promise<string>) => {
    setBusy(true);
    try {
      toast.success(await action());
      await load();
    } catch {
      toast.error("The action could not be completed. Please try again.");
    } finally {
      setBusy(false);
    }
  };

  const tiles: CountItem[] = stats
    ? STATE_TILES.map((tile) => ({
        key: tile.key,
        label: tile.label,
        value: stats.by_state[tile.key] ?? 0,
        tone: tile.tone,
        hint: tile.key === "UNREACHABLE" ? "Record requires correction" : undefined,
      }))
    : [];

  // Unreachable messages are counted as needing attention but cannot be
  // retried — the address itself is wrong. Promising to retry them would be
  // a button that quietly does nothing to most of what it names.
  const retryable = stats ? stats.needs_attention - stats.unreachable : 0;

  const columns: GridColDef<OutboxMessageRecord>[] = [
    {
      field: "created_at",
      headerName: "Queued",
      width: 160,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
          {when(params.value as string)}
        </Typography>
      ),
    },
    {
      field: "template_code",
      headerName: "Trigger",
      flex: 1,
      minWidth: 190,
      sortable: false,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13, fontWeight: 600, lineHeight: 1.3 }}>
            {params.row.template_code}
          </Typography>
          <Stack direction="row" spacing={0.75} alignItems="center" sx={{ mt: 0.25 }}>
            <ChannelChip channel={params.row.channel} />
            {params.row.language && params.row.language !== "en" && (
              <Chip
                size="small"
                variant="outlined"
                label={params.row.language}
                sx={{ fontSize: 10, height: 20 }}
              />
            )}
          </Stack>
        </Box>
      ),
    },
    {
      field: "recipient",
      headerName: "Recipient",
      flex: 1,
      minWidth: 170,
      renderCell: (params) => (
        <Typography sx={{ fontSize: 13, fontFamily: "monospace" }}>
          {params.value as string}
        </Typography>
      ),
    },
    {
      field: "state",
      headerName: "State",
      width: 130,
      renderCell: (params) => (
        <OutboxStateChip state={params.row.state} label={params.row.state_label} />
      ),
    },
    {
      field: "attempts",
      headerName: "Attempts",
      width: 80,
      align: "right",
      headerAlign: "right",
    },
    {
      field: "error",
      headerName: "Last error / next attempt",
      flex: 1.4,
      minWidth: 220,
      sortable: false,
      renderCell: (params) => {
        const row = params.row;
        if (row.error) {
          return (
            <Typography
              title={row.error}
              sx={{
                fontSize: 12,
                color: "error.main",
                overflow: "hidden",
                textOverflow: "ellipsis",
                whiteSpace: "nowrap",
              }}
            >
              {row.error}
            </Typography>
          );
        }
        if (row.next_attempt_at) {
          return (
            <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
              Retries {when(row.next_attempt_at)}
            </Typography>
          );
        }
        if (row.sent_at) {
          return (
            <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
              Sent {when(row.sent_at)}
            </Typography>
          );
        }
        return <Typography sx={{ fontSize: 12, color: "text.disabled" }}>—</Typography>;
      },
    },
    {
      field: "actions",
      headerName: "",
      width: 180,
      sortable: false,
      filterable: false,
      renderCell: (params) => {
        const row = params.row;
        return (
          <RowActions
            actions={[
              { key: "view", label: "View", onClick: () => navigate(`/notifications/outbox/${row.id}`) },
              {
                key: "retry",
                label: "Retry",
                hidden: !row.can_retry || !can("notifications.resend"),
                disabled: busy,
                onClick: () => void run(() => retryOutboxMessage(row.id)),
              },
              {
                // A SENT message is a finished attempt — reaching the person
                // means a new message, not a retry of the old one.
                key: "resend",
                label: "Send again",
                hidden: row.state !== "SENT" || !can("notifications.resend"),
                disabled: busy,
                onClick: () => void run(() => resendOutboxMessage(row.id)),
              },
              {
                key: "cancel",
                label: "Cancel",
                tone: "danger",
                hidden: !row.can_cancel || !can("notifications.cancel"),
                disabled: busy,
                onClick: () => setCancelling(row),
              },
            ]}
          />
        );
      },
    },
  ];

  return (
    <>
      <PageHeader
        title="Outbox"
        subtitle="All queued messages, with delivery attempts and controls for recovering failed messages."
        actions={
          retryable > 0 && can("notifications.resend") ? (
            <Button
              variant="contained"
              size="small"
              color="warning"
              startIcon={<RestartAltIcon sx={{ fontSize: 16 }} />}
              disabled={busy}
              onClick={() =>
                void run(async () => {
                  const { message } = await retryAllFailed();
                  return message;
                })
              }
            >
              Retry {retryable} failed
            </Button>
          ) : undefined
        }
      />

      {stats && stats.unreachable > 0 && (
        <Alert
          severity="error"
          sx={{ mb: 1.5 }}
          action={
            <Button
              size="small"
              color="inherit"
              onClick={() => setState("UNREACHABLE")}
              disabled={state === "UNREACHABLE"}
            >
              Show messages
            </Button>
          }
        >
          <Typography sx={{ fontSize: 13, fontWeight: 700 }}>
            {stats.unreachable} {stats.unreachable === 1 ? "message" : "messages"} could not be
            delivered
          </Typography>
          <Typography sx={{ fontSize: 12.5 }}>
            These beneficiaries were not notified because their records have no valid phone number.
            Correct the phone number on the farmer record, then re-issue.
          </Typography>
        </Alert>
      )}

      <CountStrip items={tiles} active={state} onSelect={setState} />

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
        onRowClick={(params) => navigate(`/notifications/outbox/${params.id}`)}
        sx={{ "& .MuiDataGrid-row": { cursor: "pointer" } }}
        slots={{
          noRowsOverlay: () => {
            const filtered = Boolean(search || state);
            return filtered ? (
              <EmptyState
                icon={OutboxIcon}
                size="compact"
                title="No messages match the current filters"
                description="Select a different state or clear the search."
                primary={{
                  label: "Clear all",
                  onClick: () => {
                    setSearch("");
                    setState(null);
                  },
                  variant: "outlined",
                }}
              />
            ) : (
              <EmptyState
                icon={OutboxIcon}
                title="The outbox is empty"
                description="Messages are listed here when a voucher is issued or redeemed, or when a sign-in code is sent. No messages have been queued."
              />
            );
          },
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search recipient, provider ID or error…"
            actions={
              can("notifications.export") ? (
                <ExportButton
                  onExport={() => exportOutboxCsv(filters)}
                  successMessage="Outbox exported. Check your downloads."
                />
              ) : undefined
            }
          />
        }
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Cancel this message?"
        message={
          cancelling
            ? `${cancelling.template_code} to ${cancelling.recipient} will not be sent. This action cannot be undone; a new copy may be queued afterwards.`
            : ""
        }
        confirmLabel="Cancel message"
        loading={busy}
        onClose={() => setCancelling(null)}
        onConfirm={() => {
          const target = cancelling;
          setCancelling(null);
          if (target) void run(() => cancelOutboxMessage(target.id));
        }}
      />
    </>
  );
}
