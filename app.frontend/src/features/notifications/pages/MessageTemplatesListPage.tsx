import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  Box,
  Button,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  MenuItem,
  Stack,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import axios from "axios";
import DescriptionIcon from "@mui/icons-material/esm/Description";
import SyncIcon from "@mui/icons-material/esm/Sync";
import TranslateIcon from "@mui/icons-material/esm/Translate";
import PageHeader from "../../../components/resource/PageHeader";
import ListToolbar from "../../../components/resource/ListToolbar";
import ResourceTable from "../../../components/resource/ResourceTable";
import EmptyState from "../../../components/resource/EmptyState";
import RowActions from "../../../components/resource/RowActions";
import { ChannelChip } from "../components/StatusChips";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { createTranslation, getTemplateCatalog, listMessageTemplates, syncMessageTemplates } from "../api";
import { SMS_LANGUAGE_LABELS } from "../types";
import type { MessageTemplateRecord, SmsLanguage, TemplateCatalog } from "../types";

export default function MessageTemplatesListPage() {
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const [rows, setRows] = useState<MessageTemplateRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [syncing, setSyncing] = useState(false);

  // "Add translation": pick a trigger and a language, get a row prefilled
  // with the English wording, land on its editor.
  const [catalog, setCatalog] = useState<TemplateCatalog | null>(null);
  const [translating, setTranslating] = useState(false);
  const [translation, setTranslation] = useState<{ code: string; language: SmsLanguage | "" }>({
    code: "",
    language: "",
  });
  const [translationError, setTranslationError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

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

  const openTranslation = async () => {
    setTranslationError(null);
    setTranslating(true);
    if (!catalog) {
      try {
        setCatalog(await getTemplateCatalog());
      } catch {
        toast.error("Unable to load the trigger list.");
        setTranslating(false);
      }
    }
  };

  const startTranslation = async () => {
    if (!translation.code || !translation.language) return;
    setSaving(true);
    setTranslationError(null);
    try {
      const created = await createTranslation(translation.code, translation.language);
      toast.success(`${created.language_label} translation started.`, {
        description: "The translation remains inactive until the wording is saved and the template is activated.",
      });
      setTranslating(false);
      setTranslation({ code: "", language: "" });
      navigate(`/notifications/templates/${created.id}/edit`);
    } catch (err) {
      const data = axios.isAxiosError(err)
        ? (err.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined)
        : undefined;
      setTranslationError(
        data?.errors ? Object.values(data.errors).flat()[0] : (data?.message ?? "Unable to start the translation."),
      );
    } finally {
      setSaving(false);
    }
  };

  // Languages a trigger does not have a row in yet.
  const missingLanguages = (code: string): SmsLanguage[] =>
    (catalog?.languages ?? [])
      .map((l) => l.value)
      .filter((value) => value !== "en" && !rows.some((row) => row.code === code && row.language === value));

  const sync = async () => {
    setSyncing(true);
    try {
      const result = await syncMessageTemplates();
      toast.success(
        result.created > 0
          ? `${result.created} new template(s) added.`
          : "All templates are already up to date.",
        result.orphaned.length > 0
          ? {
              description: `${result.orphaned.length} template(s) no longer have a trigger: ${result.orphaned.join(", ")}. These were not modified.`,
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
      width: 130,
      renderCell: (params) =>
        !params.row.is_active ? (
          <Tooltip
            title={
              params.row.language === "en"
                ? "Inactive: this trigger sends no message in any language."
                : "Draft: farmers who use this language receive the English message until this translation is activated."
            }
          >
            <Chip
              size="small"
              variant="outlined"
              label={params.row.language === "en" ? "Off" : "Draft"}
              color={params.row.language === "en" ? "error" : "warning"}
              sx={{ fontSize: 11, height: 22 }}
            />
          </Tooltip>
        ) : (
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
        subtitle="Wording of all automatic messages. Triggers and their variables are defined by the system; only the message text can be edited here."
        actions={
          can("notifications.templates") ? (
            <Stack direction="row" spacing={1}>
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
              <Button
                variant="contained"
                size="small"
                startIcon={<TranslateIcon sx={{ fontSize: 16 }} />}
                onClick={() => void openTranslation()}
              >
                Add translation
              </Button>
            </Stack>
          ) : undefined
        }
      />

      <Dialog open={translating} onClose={() => setTranslating(false)} fullWidth maxWidth="xs">
        <DialogTitle sx={{ fontSize: 16, fontWeight: 700 }}>Add a translation</DialogTitle>
        <DialogContent>
          <Typography sx={{ fontSize: 13, color: "text.secondary", mb: 2 }}>
            The new template is pre-filled with the English wording, including its placeholders. It
            remains inactive, and recipients in that language continue to receive English, until the
            translation is saved and activated.
          </Typography>
          <Stack spacing={2}>
            <TextField
              select
              label="Trigger"
              size="small"
              fullWidth
              value={translation.code}
              onChange={(e) => setTranslation({ code: e.target.value, language: "" })}
            >
              {(catalog?.triggers ?? []).map((trigger) => (
                <MenuItem key={trigger.code} value={trigger.code} disabled={missingLanguages(trigger.code).length === 0}>
                  {trigger.label}
                  {missingLanguages(trigger.code).length === 0 ? " — all languages done" : ""}
                </MenuItem>
              ))}
            </TextField>
            <TextField
              select
              label="Language"
              size="small"
              fullWidth
              disabled={!translation.code}
              value={translation.language}
              onChange={(e) => setTranslation((t) => ({ ...t, language: e.target.value as SmsLanguage }))}
            >
              {missingLanguages(translation.code).map((code) => (
                <MenuItem key={code} value={code}>
                  {SMS_LANGUAGE_LABELS[code]}
                </MenuItem>
              ))}
            </TextField>
            {translationError && (
              <Typography sx={{ fontSize: 12.5, color: "error.main" }}>{translationError}</Typography>
            )}
          </Stack>
        </DialogContent>
        <DialogActions sx={{ px: 3, pb: 2 }}>
          <Button color="inherit" onClick={() => setTranslating(false)} disabled={saving}>
            Cancel
          </Button>
          <Button
            variant="contained"
            onClick={() => void startTranslation()}
            disabled={saving || !translation.code || !translation.language}
          >
            {saving ? "Starting…" : "Start translating"}
          </Button>
        </DialogActions>
      </Dialog>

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
                  ? "Try a different search term or clear the search."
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
