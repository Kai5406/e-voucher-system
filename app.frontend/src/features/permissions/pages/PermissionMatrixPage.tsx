import { Fragment, useEffect, useMemo, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  IconButton,
  Paper,
  Stack,
  Switch,
  Tab,
  Tabs,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/esm/Add";
import DeleteIcon from "@mui/icons-material/esm/Delete";
import EditIcon from "@mui/icons-material/esm/Edit";
import RefreshIcon from "@mui/icons-material/esm/Refresh";
import LockIcon from "@mui/icons-material/esm/Lock";
import axios from "axios";
import PageHeader from "../../../components/resource/PageHeader";
import ConfirmDialog from "../../../components/resource/ConfirmDialog";
import { useToast } from "../../../lib/toast";
import {
  createRole,
  deleteRole,
  getMatrix,
  setRoleLevel,
  syncPermissions,
  toggleRolePermission,
  updateRole,
} from "../api";
import type { Level, PermissionMatrix, PermissionModule, RoleEntry } from "../types";

type MatrixTab = "modules" | "actions";

interface ActionRow {
  key: string;
  label: string;
  moduleKey: string;
  moduleLabel: string;
}

const LEVEL_LABEL: Record<Level, string> = { NONE: "None", READ: "Read only", FULL: "Full" };

function levelOf(role: RoleEntry, module: PermissionModule): Level {
  const has = (p: string) => role.permissions.includes(p);
  if (has(module.view) && has(module.update)) return "FULL";
  if (has(module.view)) return "READ";
  return "NONE";
}

function cycle(level: Level): Level {
  return level === "NONE" ? "READ" : level === "READ" ? "FULL" : "NONE";
}

function applyLevel(role: RoleEntry, module: PermissionModule, level: Level): RoleEntry {
  const without = role.permissions.filter((p) => p !== module.view && p !== module.update);
  if (level === "READ") without.push(module.view);
  if (level === "FULL") without.push(module.view, module.update);
  return { ...role, permissions: without };
}

function applyToggle(role: RoleEntry, permission: string, granted: boolean): RoleEntry {
  const without = role.permissions.filter((p) => p !== permission);
  return { ...role, permissions: granted ? [...without, permission] : without };
}

function LevelChip({ level, locked }: { level: Level; locked?: boolean }) {
  if (locked) {
    return (
      <Chip
        size="small"
        icon={<LockIcon sx={{ fontSize: 12 }} />}
        label="Full"
        color="primary"
        sx={{ fontSize: 11, height: 22, opacity: 0.7, minWidth: 88, fontWeight: 600 }}
      />
    );
  }
  if (level === "FULL") {
    return <Chip size="small" label="Full" color="success" sx={{ fontSize: 11, height: 22, minWidth: 88, fontWeight: 600 }} />;
  }
  if (level === "READ") {
    return (
      <Chip
        size="small"
        label="Read only"
        color="primary"
        variant="outlined"
        sx={{ fontSize: 11, height: 22, minWidth: 88 }}
      />
    );
  }
  return (
    <Chip
      size="small"
      label="None"
      variant="outlined"
      sx={{ fontSize: 11, height: 22, color: "text.disabled", borderColor: "divider", minWidth: 88 }}
    />
  );
}

export default function PermissionMatrixPage() {
  const toast = useToast();
  const [matrix, setMatrix] = useState<PermissionMatrix | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [info, setInfo] = useState<string | null>(null);
  const [syncing, setSyncing] = useState(false);
  const [newRoleOpen, setNewRoleOpen] = useState(false);
  const [newRoleName, setNewRoleName] = useState("");
  const [newRoleError, setNewRoleError] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [roleToDelete, setRoleToDelete] = useState<RoleEntry | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [roleToRename, setRoleToRename] = useState<RoleEntry | null>(null);
  const [renameName, setRenameName] = useState("");
  const [renameError, setRenameError] = useState<string | null>(null);
  const [renaming, setRenaming] = useState(false);
  const [tab, setTab] = useState<MatrixTab>("modules");

  const load = async () => {
    setLoading(true);
    try {
      setMatrix(await getMatrix());
      setError(null);
    } catch {
      setError("Unable to load the permission matrix.");
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    void load();
  }, []);

  const handleCell = async (role: RoleEntry, module: PermissionModule) => {
    if (role.is_super) return;
    const current = levelOf(role, module);
    const next = cycle(current);

    setMatrix((prev) =>
      prev
        ? {
            ...prev,
            roles: prev.roles.map((r) => (r.id === role.id ? applyLevel(r, module, next) : r)),
          }
        : prev,
    );

    try {
      const updated = await setRoleLevel(role.id, module.key, next);
      setMatrix((prev) =>
        prev ? { ...prev, roles: prev.roles.map((r) => (r.id === role.id ? updated : r)) } : prev,
      );
    } catch (err) {
      setMatrix((prev) =>
        prev
          ? {
              ...prev,
              roles: prev.roles.map((r) => (r.id === role.id ? applyLevel(r, module, current) : r)),
            }
          : prev,
      );
      const message = axios.isAxiosError(err)
        ? (err.response?.data as { message?: string } | undefined)?.message
        : undefined;
      setError(message ?? "Unable to update permission. Please try again.");
    }
  };

  const handleActionToggle = async (role: RoleEntry, action: ActionRow) => {
    if (role.is_super) return;
    const currently = role.permissions.includes(action.key);
    const next = !currently;

    setMatrix((prev) =>
      prev
        ? {
            ...prev,
            roles: prev.roles.map((r) => (r.id === role.id ? applyToggle(r, action.key, next) : r)),
          }
        : prev,
    );

    try {
      const updated = await toggleRolePermission(role.id, action.key, next);
      setMatrix((prev) =>
        prev ? { ...prev, roles: prev.roles.map((r) => (r.id === role.id ? updated : r)) } : prev,
      );
    } catch (err) {
      setMatrix((prev) =>
        prev
          ? {
              ...prev,
              roles: prev.roles.map((r) =>
                r.id === role.id ? applyToggle(r, action.key, currently) : r,
              ),
            }
          : prev,
      );
      const message = axios.isAxiosError(err)
        ? (err.response?.data as { message?: string } | undefined)?.message
        : undefined;
      setError(message ?? "Unable to toggle permission. Please try again.");
    }
  };

  const handleSync = async () => {
    setSyncing(true);
    setError(null);
    setInfo(null);
    try {
      const result = await syncPermissions();
      toast.success("Permissions synced.", {
        description: `${result.created} created · ${result.removed} removed · ${result.total} total.`,
      });
      await load();
    } catch {
      toast.error("Sync failed.");
    } finally {
      setSyncing(false);
    }
  };

  const handleCreateRole = async () => {
    setNewRoleError(null);
    const trimmed = newRoleName.trim();
    if (!trimmed) return;
    setCreating(true);
    try {
      const role = await createRole(trimmed);
      setMatrix((prev) =>
        prev
          ? {
              ...prev,
              roles: [...prev.roles, role].sort((a, b) => a.name.localeCompare(b.name)),
            }
          : prev,
      );
      setNewRoleName("");
      setNewRoleOpen(false);
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
        setNewRoleError(first ?? data?.message ?? "Unable to create role.");
      } else {
        setNewRoleError("Unexpected error.");
      }
    } finally {
      setCreating(false);
    }
  };

  const openRename = (role: RoleEntry) => {
    setRoleToRename(role);
    setRenameName(role.name);
    setRenameError(null);
  };

  const handleRenameRole = async () => {
    if (!roleToRename) return;
    const trimmed = renameName.trim();
    if (!trimmed || trimmed === roleToRename.name) {
      setRoleToRename(null);
      return;
    }
    setRenaming(true);
    setRenameError(null);
    try {
      const updated = await updateRole(roleToRename.id, trimmed);
      setMatrix((prev) =>
        prev
          ? {
              ...prev,
              roles: prev.roles
                .map((r) => (r.id === updated.id ? updated : r))
                .sort((a, b) => a.name.localeCompare(b.name)),
            }
          : prev,
      );
      setRoleToRename(null);
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
        setRenameError(first ?? data?.message ?? "Unable to rename role.");
      } else {
        setRenameError("Unexpected error.");
      }
    } finally {
      setRenaming(false);
    }
  };

  const handleDeleteRole = async () => {
    if (!roleToDelete) return;
    setDeleting(true);
    const name = roleToDelete.name;
    try {
      await deleteRole(roleToDelete.id);
      setMatrix((prev) =>
        prev ? { ...prev, roles: prev.roles.filter((r) => r.id !== roleToDelete.id) } : prev,
      );
      setRoleToDelete(null);
      toast.success(`Role "${name}" deleted.`);
    } catch (err) {
      const message = axios.isAxiosError(err)
        ? (err.response?.data as { message?: string } | undefined)?.message
        : undefined;
      toast.error("Unable to delete role.", { description: message });
      setRoleToDelete(null);
    } finally {
      setDeleting(false);
    }
  };

  const counts = useMemo(() => {
    if (!matrix) return { modules: 0, roles: 0, actions: 0 };
    return {
      modules: matrix.modules.length,
      roles: matrix.roles.length,
      actions: matrix.modules.reduce((n, m) => n + m.actions.length, 0),
    };
  }, [matrix]);

  const actions = useMemo<ActionRow[]>(() => {
    if (!matrix) return [];
    return matrix.modules.flatMap((m) =>
      m.actions.map((a) => ({
        key: a.key,
        label: a.label,
        moduleKey: m.key,
        moduleLabel: m.label,
      })),
    );
  }, [matrix]);

  if (loading && !matrix) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  if (!matrix) {
    return <Typography color="text.secondary">Unable to load the permission matrix.</Typography>;
  }

  const { modules, roles } = matrix;
  const colWidth = 168;
  const subtitle =
    tab === "modules"
      ? `${counts.modules} modules · ${counts.roles} roles. Click a cell to cycle None → Read only → Full.`
      : `${counts.actions} action permissions · ${counts.roles} roles. Toggle a switch to grant or revoke an action.`;

  return (
    <>
      <PageHeader
        title="Roles & Permissions"
        subtitle={subtitle}
        actions={
          <Stack direction="row" spacing={1}>
            <Button
              size="small"
              variant="outlined"
              color="inherit"
              startIcon={<RefreshIcon sx={{ fontSize: 16 }} />}
              disabled={syncing}
              onClick={handleSync}
            >
              {syncing ? "Syncing…" : "Sync permissions"}
            </Button>
            <Button
              size="small"
              variant="contained"
              startIcon={<AddIcon sx={{ fontSize: 16 }} />}
              onClick={() => setNewRoleOpen(true)}
            >
              New role
            </Button>
          </Stack>
        }
      />

      <Tabs
        value={tab}
        onChange={(_e, v: MatrixTab) => setTab(v)}
        sx={{
          mb: 2,
          minHeight: 36,
          "& .MuiTab-root": { minHeight: 36, fontSize: 12.5, fontWeight: 600, textTransform: "none" },
        }}
      >
        <Tab value="modules" label={`Module Access (${counts.modules})`} />
        <Tab value="actions" label={`Action Permissions (${counts.actions})`} />
      </Tabs>

      {info && (
        <Alert severity="success" sx={{ mb: 2 }} onClose={() => setInfo(null)}>
          {info}
        </Alert>
      )}
      {error && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
          {error}
        </Alert>
      )}

      <Paper
        variant="outlined"
        sx={{
          borderRadius: 2,
          overflow: "auto",
          maxHeight: "calc(100vh - 300px)",
          borderColor: "divider",
        }}
      >
        <Box
          sx={{
            display: "grid",
            gridTemplateColumns: `280px repeat(${roles.length}, ${colWidth}px)`,
            minWidth: "fit-content",
          }}
        >
          {/* Top-left corner */}
          <Box
            sx={{
              position: "sticky",
              top: 0,
              left: 0,
              zIndex: 3,
              bgcolor: "background.paper",
              borderBottom: 1,
              borderRight: 1,
              borderColor: "divider",
              px: 2,
              py: 1.5,
              display: "flex",
              alignItems: "center",
            }}
          >
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
              }}
            >
              {tab === "modules" ? "Module" : "Action"}
            </Typography>
          </Box>

          {/* Role column headers */}
          {roles.map((role) => {
            const userCount = role.users_count ?? 0;
            const hasUsers = userCount > 0;
            const userLabel = `${userCount} ${userCount === 1 ? "user" : "users"}`;
            return (
              <Box
                key={role.id}
                sx={{
                  position: "sticky",
                  top: 0,
                  zIndex: 2,
                  bgcolor: role.is_super ? "rgba(0,110,182,0.04)" : "background.paper",
                  borderBottom: 1,
                  borderRight: 1,
                  borderColor: "divider",
                  px: 1.25,
                  py: 1.25,
                  display: "flex",
                  flexDirection: "column",
                  alignItems: "center",
                  gap: 0.5,
                }}
              >
                <Stack direction="row" alignItems="center" justifyContent="center" gap={0.5}>
                  <Typography sx={{ fontSize: 12.5, fontWeight: 700, textTransform: "capitalize" }}>
                    {role.name}
                  </Typography>
                  {role.is_super && <LockIcon sx={{ fontSize: 12, color: "primary.main" }} />}
                </Stack>
                {role.is_super ? (
                  <Typography sx={{ fontSize: 10, color: "text.disabled", textAlign: "center" }}>
                    Super role · all access
                  </Typography>
                ) : (
                  <>
                    <Typography sx={{ fontSize: 10, color: "text.disabled" }}>
                      {userLabel}
                    </Typography>
                    <Stack direction="row" gap={0.25}>
                      <Tooltip title="Rename role">
                        <IconButton size="small" onClick={() => openRename(role)}>
                          <EditIcon sx={{ fontSize: 14 }} />
                        </IconButton>
                      </Tooltip>
                      <Tooltip
                        title={
                          hasUsers
                            ? `Cannot delete — ${userLabel} still assigned. Reassign before deleting.`
                            : "Delete role"
                        }
                      >
                        <span>
                          <IconButton
                            size="small"
                            color="error"
                            disabled={hasUsers}
                            onClick={() => setRoleToDelete(role)}
                          >
                            <DeleteIcon sx={{ fontSize: 14 }} />
                          </IconButton>
                        </span>
                      </Tooltip>
                    </Stack>
                  </>
                )}
              </Box>
            );
          })}

          {tab === "modules"
            ? modules.map((module) => (
                <Fragment key={module.key}>
                  <Box
                    sx={{
                      position: "sticky",
                      left: 0,
                      zIndex: 1,
                      bgcolor: "background.paper",
                      borderBottom: 1,
                      borderRight: 1,
                      borderColor: "divider",
                      px: 2,
                      py: 1.5,
                      display: "flex",
                      flexDirection: "column",
                      justifyContent: "center",
                    }}
                  >
                    <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{module.label}</Typography>
                    <Typography sx={{ fontSize: 11, color: "text.secondary" }}>
                      {module.actions.length === 0
                        ? "module access only"
                        : `${module.actions.length} action${module.actions.length === 1 ? "" : "s"}`}
                    </Typography>
                  </Box>

                  {roles.map((role) => {
                    const level = levelOf(role, module);
                    const locked = role.is_super;
                    return (
                      <Box
                        key={`${module.key}-${role.id}`}
                        onClick={locked ? undefined : () => void handleCell(role, module)}
                        role={locked ? undefined : "button"}
                        aria-label={
                          locked
                            ? `${role.name} has all permissions (super role)`
                            : `${role.name} for ${module.label}: ${LEVEL_LABEL[level]}. Click to change.`
                        }
                        sx={{
                          borderBottom: 1,
                          borderRight: 1,
                          borderColor: "divider",
                          px: 1.25,
                          py: 1.25,
                          display: "flex",
                          alignItems: "center",
                          justifyContent: "center",
                          cursor: locked ? "default" : "pointer",
                          bgcolor: locked ? "rgba(0,110,182,0.04)" : undefined,
                          transition: "background .1s ease",
                          "&:hover": locked ? undefined : { bgcolor: "rgba(0,110,182,0.06)" },
                        }}
                      >
                        <LevelChip level={level} locked={locked} />
                      </Box>
                    );
                  })}
                </Fragment>
              ))
            : actions.length === 0
              ? (
                  <Box
                    sx={{
                      gridColumn: `1 / span ${roles.length + 1}`,
                      px: 3,
                      py: 6,
                      textAlign: "center",
                      color: "text.disabled",
                      fontSize: 13,
                    }}
                  >
                    No action permissions are defined in the catalog.
                  </Box>
                )
              : actions.map((action) => (
                  <Fragment key={action.key}>
                    <Box
                      sx={{
                        position: "sticky",
                        left: 0,
                        zIndex: 1,
                        bgcolor: "background.paper",
                        borderBottom: 1,
                        borderRight: 1,
                        borderColor: "divider",
                        px: 2,
                        py: 1.25,
                        display: "flex",
                        flexDirection: "column",
                        justifyContent: "center",
                      }}
                    >
                      <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{action.label}</Typography>
                      <Typography sx={{ fontSize: 11, color: "text.secondary" }}>
                        {action.moduleLabel} · <Box component="span" sx={{ fontFamily: "monospace" }}>{action.key}</Box>
                      </Typography>
                    </Box>

                    {roles.map((role) => {
                      const granted = role.permissions.includes(action.key);
                      const locked = role.is_super;
                      return (
                        <Box
                          key={`${action.key}-${role.id}`}
                          sx={{
                            borderBottom: 1,
                            borderRight: 1,
                            borderColor: "divider",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "center",
                            bgcolor: locked ? "rgba(0,110,182,0.04)" : undefined,
                          }}
                        >
                          <Switch
                            size="small"
                            checked={locked ? true : granted}
                            disabled={locked}
                            onChange={() => void handleActionToggle(role, action)}
                            inputProps={{
                              "aria-label": `${role.name} for ${action.label}: ${
                                locked || granted ? "granted" : "not granted"
                              }. Toggle to change.`,
                            }}
                            color="success"
                          />
                        </Box>
                      );
                    })}
                  </Fragment>
                ))}
        </Box>
      </Paper>

      <Dialog
        open={newRoleOpen}
        onClose={() => !creating && setNewRoleOpen(false)}
        maxWidth="xs"
        fullWidth
      >
        <DialogTitle>New role</DialogTitle>
        <DialogContent>
          {newRoleError && (
            <Alert severity="error" sx={{ mb: 2 }}>
              {newRoleError}
            </Alert>
          )}
          <TextField
            autoFocus
            fullWidth
            label="Role name"
            placeholder="e.g. analyst"
            helperText="Lowercase letters, numbers, dashes and underscores only."
            value={newRoleName}
            onChange={(event) => setNewRoleName(event.target.value)}
            sx={{ mt: 1 }}
            onKeyDown={(event) => {
              if (event.key === "Enter" && newRoleName.trim() && !creating) {
                void handleCreateRole();
              }
            }}
          />
        </DialogContent>
        <DialogActions sx={{ px: 3, pb: 2 }}>
          <Button onClick={() => setNewRoleOpen(false)} color="inherit" disabled={creating}>
            Cancel
          </Button>
          <Button
            variant="contained"
            disabled={creating || !newRoleName.trim()}
            onClick={() => void handleCreateRole()}
          >
            {creating ? "Creating…" : "Create role"}
          </Button>
        </DialogActions>
      </Dialog>

      <Dialog
        open={Boolean(roleToRename)}
        onClose={() => !renaming && setRoleToRename(null)}
        maxWidth="xs"
        fullWidth
      >
        <DialogTitle>Rename role</DialogTitle>
        <DialogContent>
          {renameError && (
            <Alert severity="error" sx={{ mb: 2 }}>
              {renameError}
            </Alert>
          )}
          <TextField
            autoFocus
            fullWidth
            label="Role name"
            helperText="Lowercase letters, numbers, dashes and underscores only."
            value={renameName}
            onChange={(event) => setRenameName(event.target.value)}
            sx={{ mt: 1 }}
            onKeyDown={(event) => {
              if (event.key === "Enter" && renameName.trim() && !renaming) {
                void handleRenameRole();
              }
            }}
          />
        </DialogContent>
        <DialogActions sx={{ px: 3, pb: 2 }}>
          <Button onClick={() => setRoleToRename(null)} color="inherit" disabled={renaming}>
            Cancel
          </Button>
          <Button
            variant="contained"
            disabled={
              renaming || !renameName.trim() || renameName.trim() === roleToRename?.name
            }
            onClick={() => void handleRenameRole()}
          >
            {renaming ? "Saving…" : "Save"}
          </Button>
        </DialogActions>
      </Dialog>

      <ConfirmDialog
        open={Boolean(roleToDelete)}
        title="Delete role"
        message={`Delete the "${roleToDelete?.name}" role? This action cannot be undone.`}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={handleDeleteRole}
        onClose={() => setRoleToDelete(null)}
      />
    </>
  );
}
