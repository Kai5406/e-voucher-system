import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from "react";
import { Box, IconButton, Slide, Stack, Typography } from "@mui/material";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircle";
import ErrorOutlineIcon from "@mui/icons-material/esm/ErrorOutline";
import InfoOutlinedIcon from "@mui/icons-material/esm/InfoOutlined";
import WarningAmberIcon from "@mui/icons-material/esm/WarningAmber";
import CloseIcon from "@mui/icons-material/esm/Close";

/**
 * Global toast notification system. Stacked top-right, auto-dismiss, brand
 * voice. Replaces the inline "set error/info into state then render an Alert"
 * pattern that lived inside every form.
 *
 * Usage:
 *   const toast = useToast();
 *   toast.success("Farmer validated.");
 *   toast.error("Could not save.", { description: "Try again or contact support." });
 *
 * Programmatic dismiss: `const id = toast.success(...); toast.dismiss(id);`
 */

type ToastTone = "success" | "error" | "warning" | "info";

interface ToastOptions {
  /** Sub-line under the main message. Optional. */
  description?: string;
  /** Milliseconds before auto-dismiss. Defaults: success 3500, info 4000, warning 5000, error 6000. */
  durationMs?: number;
}

interface ToastEntry extends ToastOptions {
  id: string;
  tone: ToastTone;
  message: string;
}

interface ToastContextValue {
  success: (message: string, options?: ToastOptions) => string;
  error: (message: string, options?: ToastOptions) => string;
  warning: (message: string, options?: ToastOptions) => string;
  info: (message: string, options?: ToastOptions) => string;
  dismiss: (id: string) => void;
}

const ToastContext = createContext<ToastContextValue | null>(null);

const TONE_DURATIONS: Record<ToastTone, number> = {
  success: 3500,
  info: 4000,
  warning: 5000,
  error: 6000,
};

const TONE_ICONS: Record<ToastTone, typeof CheckCircleIcon> = {
  success: CheckCircleIcon,
  error: ErrorOutlineIcon,
  warning: WarningAmberIcon,
  info: InfoOutlinedIcon,
};

const TONE_COLORS: Record<ToastTone, { ring: string; fg: string }> = {
  success: { ring: "#006eb6", fg: "primary.main" },
  error: { ring: "#c62828", fg: "#b71c1c" },
  warning: { ring: "#f9a825", fg: "#8d6e00" },
  info: { ring: "#1565c0", fg: "#0d47a1" },
};

function ToastCard({ toast, onDismiss }: { toast: ToastEntry; onDismiss: () => void }) {
  const Icon = TONE_ICONS[toast.tone];
  const colors = TONE_COLORS[toast.tone];

  return (
    <Slide in direction="left" mountOnEnter unmountOnExit>
      <Box
        role="status"
        aria-live={toast.tone === "error" || toast.tone === "warning" ? "assertive" : "polite"}
        sx={{
          minWidth: 320,
          maxWidth: 420,
          bgcolor: "background.paper",
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          boxShadow: "0 14px 32px rgba(15, 23, 42, 0.12)",
          overflow: "hidden",
          position: "relative",
        }}
      >
        <Box
          aria-hidden
          sx={{
            position: "absolute",
            left: 0,
            top: 0,
            bottom: 0,
            width: 4,
            bgcolor: colors.ring,
          }}
        />
        <Stack direction="row" alignItems="flex-start" gap={1.5} sx={{ pl: 2.5, pr: 1, py: 1.5 }}>
          <Icon sx={{ fontSize: 20, color: colors.fg, mt: 0.125, flexShrink: 0 }} />
          <Box sx={{ flex: 1, minWidth: 0 }}>
            <Typography sx={{ fontSize: 13.5, fontWeight: 600, color: "text.primary", lineHeight: 1.35 }}>
              {toast.message}
            </Typography>
            {toast.description && (
              <Typography sx={{ fontSize: 12.5, color: "text.secondary", mt: 0.25, lineHeight: 1.4 }}>
                {toast.description}
              </Typography>
            )}
          </Box>
          <IconButton size="small" onClick={onDismiss} sx={{ flexShrink: 0, mt: -0.25 }} aria-label="Dismiss">
            <CloseIcon sx={{ fontSize: 16 }} />
          </IconButton>
        </Stack>
      </Box>
    </Slide>
  );
}

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<ToastEntry[]>([]);
  const timeouts = useRef<Map<string, ReturnType<typeof setTimeout>>>(new Map());

  const dismiss = useCallback((id: string) => {
    setToasts((prev) => prev.filter((t) => t.id !== id));
    const handle = timeouts.current.get(id);
    if (handle) {
      clearTimeout(handle);
      timeouts.current.delete(id);
    }
  }, []);

  const push = useCallback(
    (tone: ToastTone, message: string, options?: ToastOptions): string => {
      const id = `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
      const entry: ToastEntry = { id, tone, message, ...options };
      setToasts((prev) => [...prev, entry]);

      const duration = options?.durationMs ?? TONE_DURATIONS[tone];
      if (duration > 0) {
        const handle = setTimeout(() => dismiss(id), duration);
        timeouts.current.set(id, handle);
      }
      return id;
    },
    [dismiss],
  );

  const api = useMemo<ToastContextValue>(
    () => ({
      success: (m, o) => push("success", m, o),
      error: (m, o) => push("error", m, o),
      warning: (m, o) => push("warning", m, o),
      info: (m, o) => push("info", m, o),
      dismiss,
    }),
    [push, dismiss],
  );

  return (
    <ToastContext.Provider value={api}>
      {children}
      <Box
        sx={{
          position: "fixed",
          top: 80,
          right: 16,
          zIndex: (t) => t.zIndex.snackbar,
          display: "flex",
          flexDirection: "column",
          gap: 1.25,
          pointerEvents: "none",
          "& > *": { pointerEvents: "auto" },
        }}
      >
        {toasts.map((t) => (
          <ToastCard key={t.id} toast={t} onDismiss={() => dismiss(t.id)} />
        ))}
      </Box>
    </ToastContext.Provider>
  );
}

export function useToast(): ToastContextValue {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    throw new Error("useToast must be used within a ToastProvider");
  }
  return ctx;
}
