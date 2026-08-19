import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Divider,
  FormControlLabel,
  Stack,
  Switch,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import RestartAltIcon from "@mui/icons-material/esm/RestartAlt";
import PageHeader from "../../../components/resource/PageHeader";
import FormField from "../../../components/resource/FormField";
import FormSection from "../../../components/form/FormSection";
import FormShell from "../../../components/form/FormShell";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import { ChannelChip } from "../components/StatusChips";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import {
  getMessageTemplate,
  previewMessageTemplate,
  resetMessageTemplate,
  updateMessageTemplate,
} from "../api";
import type { MessageTemplateRecord, TemplatePreview } from "../types";

/**
 * The template builder.
 *
 * The editable surface is deliberately narrow: wording only. Triggers and their
 * variables come from the catalog in code, so an author can change how a message
 * reads but cannot invent an event that never fires or reference a value nothing
 * supplies. The preview prices every keystroke, because the difference between a
 * 160- and a 161-character template is the national SMS bill doubling.
 */
export default function MessageTemplateEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const toast = useToast();
  const { can } = useAuth();

  const editable = can("notifications.templates");

  const [template, setTemplate] = useState<MessageTemplateRecord | null>(null);
  const [body, setBody] = useState("");
  const [subject, setSubject] = useState("");
  const [isActive, setIsActive] = useState(true);

  const [preview, setPreview] = useState<TemplatePreview | null>(null);
  const [previewing, setPreviewing] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [confirmReset, setConfirmReset] = useState(false);

  const bodyRef = useRef<HTMLTextAreaElement | null>(null);

  const apply = useCallback((record: MessageTemplateRecord) => {
    setTemplate(record);
    setBody(record.body);
    setSubject(record.subject ?? "");
    setIsActive(record.is_active);
  }, []);

  useEffect(() => {
    void getMessageTemplate(id).then(apply);
  }, [id, apply]);

  // Debounced live preview. Every keystroke would be a request per character on
  // a body someone is still typing; 400ms is long enough to be quiet and short
  // enough that the segment count feels immediate.
  useEffect(() => {
    if (!template || body === "") return;
    let cancelled = false;
    setPreviewing(true);
    const timer = setTimeout(() => {
      previewMessageTemplate(template.code, body)
        .then((result) => {
          if (!cancelled) setPreview(result);
        })
        .catch(() => {
          /* Preview is advisory — a failure must not block editing. */
        })
        .finally(() => {
          if (!cancelled) setPreviewing(false);
        });
    }, 400);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [body, template]);

  const supportsEmail = template?.channels.includes("EMAIL") ?? false;

  const dirty = useMemo(() => {
    if (!template) return false;
    return (
      body !== template.body ||
      subject !== (template.subject ?? "") ||
      isActive !== template.is_active
    );
  }, [template, body, subject, isActive]);

  /** Paste a placeholder at the caret rather than making the author type braces. */
  const insert = (placeholder: string) => {
    const field = bodyRef.current;
    if (!field) {
      setBody((current) => `${current}${placeholder}`);
      return;
    }
    const start = field.selectionStart ?? body.length;
    const end = field.selectionEnd ?? body.length;
    const next = body.slice(0, start) + placeholder + body.slice(end);
    setBody(next);
    // Restore the caret after React re-renders, or it jumps to the end and the
    // author loses their place mid-sentence.
    requestAnimationFrame(() => {
      field.focus();
      const caret = start + placeholder.length;
      field.setSelectionRange(caret, caret);
    });
  };

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!template) return;

    setSaving(true);
    setError(null);
    try {
      const saved = await updateMessageTemplate(template.id, {
        body,
        subject: supportsEmail ? subject || null : undefined,
        is_active: isActive,
      });
      apply(saved);
      toast.success("Template saved.", {
        description: `${saved.label} now sends with your wording.`,
      });
    } catch (err) {
      const response = (err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } })
        .response?.data;
      const first = response?.errors ? Object.values(response.errors)[0]?.[0] : undefined;
      setError(first ?? response?.message ?? "Could not save the template.");
    } finally {
      setSaving(false);
    }
  };

  const reset = async () => {
    if (!template) return;
    setSaving(true);
    try {
      apply(await resetMessageTemplate(template.id));
      toast.success("Restored the wording this trigger shipped with.");
    } catch {
      toast.error("Could not reset the template.");
    } finally {
      setSaving(false);
      setConfirmReset(false);
    }
  };

  if (!template) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const segments = preview?.segments ?? template.segments;
  const characters = preview?.characters ?? template.characters;
  const encoding = preview?.encoding ?? template.encoding;
  const unknown = preview?.unknown_variables ?? [];
  const unused = preview?.unused_variables ?? [];

  const sidebar = (
    <>
      <Card>
        <CardContent sx={{ p: 2.5 }}>
          <Typography
            sx={{ fontFamily: '"Albert Sans", sans-serif', fontSize: 14.5, fontWeight: 700, mb: 0.5 }}
          >
            Variables
          </Typography>
          <Typography sx={{ fontSize: 12, color: "text.secondary", mb: 1.5 }}>
            Click one to drop it in at the cursor. These are the only values this trigger
            supplies.
          </Typography>
          <Stack spacing={1}>
            {template.variables.map((variable) => (
              <Tooltip
                key={variable.name}
                placement="left"
                title={`${variable.description} — e.g. “${variable.sample}”`}
              >
                <Box
                  onClick={editable ? () => insert(variable.placeholder) : undefined}
                  sx={{
                    px: 1.25,
                    py: 0.75,
                    borderRadius: 1.5,
                    border: 1,
                    borderColor: "divider",
                    cursor: editable ? "pointer" : "default",
                    transition: "border-color .12s ease, background-color .12s ease",
                    ...(editable && {
                      "&:hover": {
                        borderColor: "primary.light",
                        bgcolor: "rgba(0,110,182,0.04)",
                      },
                    }),
                  }}
                >
                  <Typography
                    sx={{ fontSize: 12.5, fontFamily: "monospace", color: "primary.main" }}
                  >
                    {variable.placeholder}
                  </Typography>
                  <Typography sx={{ fontSize: 11, color: "text.secondary", lineHeight: 1.4 }}>
                    {variable.description}
                  </Typography>
                </Box>
              </Tooltip>
            ))}
          </Stack>
        </CardContent>
      </Card>

      <Card>
        <CardContent sx={{ p: 2.5 }}>
          <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 1 }}>
            <Typography
              sx={{ fontFamily: '"Albert Sans", sans-serif', fontSize: 14.5, fontWeight: 700 }}
            >
              Preview
            </Typography>
            {previewing && <CircularProgress size={13} thickness={5} />}
          </Stack>
          <Typography sx={{ fontSize: 12, color: "text.secondary", mb: 1.5 }}>
            Rendered with sample values — this is what a beneficiary reads.
          </Typography>

          <Box
            sx={{
              p: 1.5,
              borderRadius: 2,
              bgcolor: "rgba(46,125,50,0.06)",
              border: 1,
              borderColor: "divider",
              fontSize: 13,
              lineHeight: 1.55,
              whiteSpace: "pre-wrap",
              minHeight: 60,
            }}
          >
            {preview?.rendered ?? template.preview}
          </Box>

          <Stack direction="row" spacing={0.75} sx={{ mt: 1.5, flexWrap: "wrap", rowGap: 0.75 }}>
            <Chip
              size="small"
              label={`${characters} chars`}
              sx={{ fontSize: 11, height: 22 }}
              variant="outlined"
            />
            <Chip
              size="small"
              label={`${segments} segment${segments === 1 ? "" : "s"}`}
              color={segments > 1 ? "warning" : "success"}
              sx={{ fontSize: 11, height: 22, fontWeight: 700 }}
            />
            <Chip
              size="small"
              label={encoding}
              variant="outlined"
              sx={{ fontSize: 11, height: 22 }}
            />
          </Stack>

          {segments > 1 && (
            <Typography sx={{ mt: 1.25, fontSize: 11.5, color: "warning.dark", lineHeight: 1.5 }}>
              Billed as {segments} messages per recipient. At national volume that is{" "}
              {segments}× the SMS budget for this trigger.
            </Typography>
          )}
          {encoding === "UCS-2" && (
            <Typography sx={{ mt: 1, fontSize: 11.5, color: "warning.dark", lineHeight: 1.5 }}>
              A character outside the GSM-7 alphabet dropped this to 70 characters per segment —
              usually a curly quote or dash pasted from a word processor.
            </Typography>
          )}
        </CardContent>
      </Card>
    </>
  );

  return (
    <>
      <PageHeader
        title={template.label}
        subtitle={template.description ?? undefined}
        crumbs={[
          { label: "Message templates", to: "/notifications/templates" },
          { label: template.label },
        ]}
        actions={
          editable && !template.is_default ? (
            <Button
              variant="outlined"
              size="small"
              color="inherit"
              startIcon={<RestartAltIcon sx={{ fontSize: 16 }} />}
              onClick={() => setConfirmReset(true)}
              sx={{ borderColor: "divider" }}
            >
              Reset to default
            </Button>
          ) : undefined
        }
      />

      {!editable && (
        <Alert severity="info" sx={{ mb: 2 }}>
          You can read this template but not change it. Editing message wording needs the
          “Edit message templates” permission.
        </Alert>
      )}

      <Box component="form" onSubmit={submit}>
        <FormShell
          sidebar={sidebar}
          banner={error}
          submitLabel="Save wording"
          submitting={saving}
          submitDisabled={!editable || !dirty || unknown.length > 0}
          bannerHint={
            unknown.length > 0
              ? "Unknown variable — fix before saving"
              : dirty
                ? "Unsaved changes"
                : undefined
          }
          onCancel={() => navigate("/notifications/templates")}
        >
          <FormSection
            title="Message"
            description={
              <>
                Trigger <code>{template.code}</code> ·{" "}
                {template.channels.map((channel) => (
                  <Box component="span" key={channel} sx={{ mr: 0.5 }}>
                    <ChannelChip channel={channel} />
                  </Box>
                ))}
              </>
            }
          >
            {supportsEmail && (
              <FormField
                label="Email subject"
                hint="Used only when this message goes out by email."
              >
                <TextField
                  value={subject}
                  onChange={(event) => setSubject(event.target.value)}
                  disabled={!editable}
                  fullWidth
                  size="small"
                  hiddenLabel
                  placeholder={template.default_subject ?? ""}
                />
              </FormField>
            )}

            <FormField
              label="Body"
              required
              hint={`Placeholders use braces, e.g. {${template.variables[0]?.name ?? "variable"}}. Anything else is sent literally.`}
            >
              <TextField
                value={body}
                onChange={(event) => setBody(event.target.value)}
                disabled={!editable}
                inputRef={bodyRef}
                fullWidth
                multiline
                minRows={5}
                size="small"
                hiddenLabel
                sx={{ "& .MuiInputBase-input": { fontSize: 14, lineHeight: 1.6 } }}
              />
            </FormField>

            {unknown.length > 0 && (
              <Alert severity="error">
                <Typography sx={{ fontSize: 13, fontWeight: 700, mb: 0.5 }}>
                  {unknown.length === 1 ? "This variable" : "These variables"} will never be
                  filled in
                </Typography>
                <Typography sx={{ fontSize: 13 }}>
                  {unknown.map((name) => `{${name}}`).join(", ")} — the trigger does not supply{" "}
                  {unknown.length === 1 ? "it" : "them"}, so{" "}
                  {unknown.length === 1 ? "it" : "they"} would be sent as literal text to every
                  recipient.
                </Typography>
              </Alert>
            )}

            {unused.length > 0 && (
              <Alert severity="warning">
                <Typography sx={{ fontSize: 13 }}>
                  Not used: {unused.map((name) => `{${name}}`).join(", ")}. That may be
                  deliberate — dropping a variable saves characters — but check you did not lose
                  one by accident.
                </Typography>
              </Alert>
            )}

            <Divider />

            <FormControlLabel
              control={
                <Switch
                  checked={isActive}
                  onChange={(event) => setIsActive(event.target.checked)}
                  disabled={!editable}
                />
              }
              label={
                <Box>
                  <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>Active</Typography>
                  <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                    Turning this off stops the message going out at all — the trigger still
                    fires, but nothing reaches the recipient.
                  </Typography>
                </Box>
              }
            />
          </FormSection>
        </FormShell>
      </Box>

      <ConfirmDialog
        open={confirmReset}
        title="Restore the default wording?"
        message="Your edits to this template will be replaced by the text it shipped with. This cannot be undone."
        confirmLabel="Reset"
        loading={saving}
        onClose={() => setConfirmReset(false)}
        onConfirm={() => void reset()}
      />
    </>
  );
}
