import { useEffect, useState } from "react";
import { Box, Button, MenuItem, Stack, TextField } from "@mui/material";
import HistoryIcon from "@mui/icons-material/esm/History";
import PageHeader from "../../../components/resource/PageHeader";
import EmptyState from "../../../components/resource/EmptyState";
import ActivityFeed from "../components/ActivityFeed";
import { listAuditEvents } from "../api";
import type { AuditEvent } from "../types";

const ACTIONS = [
  "",
  "farmer.registered",
  "farmer.updated",
  "farmer.deleted",
  "farmer.validation_changed",
  "voucher.allocated",
  "voucher.cancelled",
  "voucher.deleted",
  "role.created",
  "role.renamed",
  "role.deleted",
  "role.module_level_set",
  "role.permission_toggled",
];

export default function AuditLogPage() {
  const [events, setEvents] = useState<AuditEvent[] | null>(null);
  const [loading, setLoading] = useState(true);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [actionFilter, setActionFilter] = useState("");

  const load = (p: number, a: string) => {
    setLoading(true);
    void listAuditEvents({ page: p, per_page: 25, action: a || undefined })
      .then((res) => {
        setEvents(res.data);
        setLastPage(res.meta.last_page);
      })
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    load(page, actionFilter);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page, actionFilter]);

  return (
    <>
      <PageHeader
        title="Audit log"
        subtitle="Every consequential action across the programme — who did what, when, and on what."
        actions={
          <TextField
            select
            size="small"
            label="Action"
            value={actionFilter}
            onChange={(e) => {
              setActionFilter(e.target.value);
              setPage(1);
            }}
            sx={{ minWidth: 220 }}
          >
            {ACTIONS.map((a) => (
              <MenuItem key={a || "all"} value={a}>
                {a || "All actions"}
              </MenuItem>
            ))}
          </TextField>
        }
      />

      <Box
        sx={{
          p: 2.5,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
        }}
      >
        {!loading && events && events.length === 0 ? (
          <EmptyState
            icon={HistoryIcon}
            title="No activity yet"
            description="Once people start registering farmers, allocating vouchers, or changing roles, the audit trail will appear here."
          />
        ) : (
          <ActivityFeed events={events} loading={loading} showSubject />
        )}
      </Box>

      {lastPage > 1 && (
        <Stack direction="row" justifyContent="space-between" alignItems="center" sx={{ mt: 2 }}>
          <Button size="small" disabled={page <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}>
            ← Newer
          </Button>
          <Box sx={{ fontSize: 12, color: "text.secondary" }}>
            Page {page} of {lastPage}
          </Box>
          <Button
            size="small"
            disabled={page >= lastPage}
            onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
          >
            Older →
          </Button>
        </Stack>
      )}
    </>
  );
}
