import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Box, Button, Chip, Stack, Tooltip, Typography } from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import DescriptionIcon from "@mui/icons-material/esm/Description";
import SyncIcon from "@mui/icons-material/esm/Sync";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import RowActions from "../../../components/resource/RowActions";
import { ChannelChip } from "../components/StatusChips";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { listMessageTemplates, syncMessageTemplates } from "../api";
import type { MessageTemplateRecord } from "../types";

export default function MessageTemplatesListPage() {
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const [rows, setRows] = useState<MessageTemplateRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [syncing, setSyncing] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setRows(await listMessageTemplates());
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const sync = async () => {
    setSyncing(true);
    try {
      const result = await syncMessageTemplates();
      toast.success(
        result.created > 0
          ? `${result.created} new template(s) added.`
          : "Everything is already in sync.",
        result.orphaned.length > 0
          ? {
              description: `${result.orphaned.length} template(s) no longer have a trigger: ${result.orphaned.join(", ")}. They were left untouched.`,
            }
          : undefined,
      );
      await load();
    } catch {
      toast.error("Sync failed. Please try again.");
    } finally {
      setSyncing(false);
    }
  };

  // Client-side filter: there are a handful of triggers, so a round trip per
  // keystroke would be more machinery than the problem deserves.
  const term = search.trim().toLowerCase();
  const visible = term
    ? rows.filter(
        (row) =>
          row.code.toLowerCase().includes(term) ||
          row.label.toLowerCase().includes(term) ||
          row.body.toLowerCase().includes(term),
      )
    : rows;

  const columns: GridColDef<MessageTemplateRecord>[] = [
    {
      field: "label",
      headerName: "Trigger",
      flex: 1,
      minWidth: 220,
      renderCell: (params) => (
        <Box sx={{ lineHeight: 1.3, py: 0.25 }}>
          <Typography sx={{ fontSize: 13.5, fontWeight: 600, lineHeight: 1.3 }}>
            {params.row.label}
          </Typography>
          <Typography
            sx={{ fontSize: 11.5, color: "text.secondary", fontFamily: "monospace", lineHeight: 1.3 }}
          >
            {params.row.code}
          </Typography>
        </Box>
      ),
    },
    {
      field: "body",
      headerName: "Wording",
      flex: 2,
      minWidth: 280,
      sortable: false,
      renderCell: (params) => (
        <Typography
          title={params.row.preview}
          sx={{
            fontSize: 12.5,
            color: "text.secondary",
            overflow: "hidden",
            textOverflow: "ellipsis",
            whiteSpace: "nowrap",
          }}
        >
          {params.row.body}
        </Typography>
      ),
    },
    {
      field: "channels",
      headerName: "Channel",
      width: 150,
      sortable: false,
      renderCell: (params) => (
        <Stack direction="row" spacing={0.5}>
          {params.row.channels.map((channel) => (
            <ChannelChip key={channel} channel={channel} />
          ))}
        </Stack>
      ),
    },
    {
      field: "language_label",
      headerName: "Language",
      width: 110,
    },
    {
      field: "segments",
      headerName: "Segments",
      width: 130,
      align: "right",
      headerAlign: "right",
      renderCell: (params) => (
        <Tooltip
          placement="top"
          title={
            params.row.segments > 1
              ? `${params.row.characters} characters in ${params.row.encoding} — this message is billed as ${params.row.segments} SMS.`
              : `${params.row.characters} characters, ${params.row.encoding}.`
          }
        >
          <Chip
            size="small"
            label={`${params.row.segments}×`}
            color={params.row.segments > 1 ? "warning" : "default"}
            sx={{ fontSize: 11, height: 22, fontWeight: 700 }}
          />
        </Tooltip>
      ),
    },
    {
      field: "is_default",
      headerName: "State",
      width: 120,
      renderCell: (params) => (
        <Chip
          size="small"
          variant="outlined"
          label={params.row.is_default ? "Default" : "Edited"}
          color={params.row.is_default ? "default" : "primary"}
          sx={{ fontSize: 11, height: 22 }}
        />
      ),
    },
    {
      field: "actions",
      headerName: "",
      width: 90,
      sortable: false,
      filterable: false,
      renderCell: (params) => (
        <RowActions
          actions={[
            {
              key: "edit",
              label: can("notifications.templates") ? "Edit" : "View",
              onClick: () => navigate(`/notifications/templates/${params.row.id}/edit`),
            },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Message templates"
        subtitle="The wording of every automatic message. Triggers and their variables are fixed in code — what you edit here is the text around them."
        actions={
          can("notifications.templates") ? (
            <Button
              variant="outlined"
              size="small"
              color="inherit"
              disabled={syncing}
              startIcon={<SyncIcon sx={{ fontSize: 16 }} />}
              onClick={() => void sync()}
              sx={{ borderColor: "divider" }}
            >
              {syncing ? "Syncing…" : "Sync triggers"}
            </Button>
          ) : undefined
        }
      />

      <ResourceTable
        rows={visible}
        columns={columns}
        loading={loading}
        getRowId={(row) => row.id}
        onRowClick={(params) => navigate(`/notifications/templates/${params.id}/edit`)}
        sx={{ "& .MuiDataGrid-row": { cursor: "pointer" } }}
        slots={{
          noRowsOverlay: () => (
            <EmptyState
              icon={DescriptionIcon}
              title={term ? "No template matches that search" : "No templates yet"}
              description={
                term
                  ? "Try a different word, or clear the search."
                  : "Templates are mirrored from the trigger catalog. Use “Sync triggers” to create them."
              }
              primary={
                term
                  ? { label: "Clear search", onClick: () => setSearch(""), variant: "outlined" }
                  : undefined
              }
            />
          ),
        }}
        toolbar={
          <ListToolbar
            search={search}
            onSearchChange={setSearch}
            searchPlaceholder="Search trigger or wording…"
          />
        }
      />
    </>
  );
}
