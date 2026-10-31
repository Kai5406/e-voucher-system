import { Component, type ErrorInfo, type ReactNode } from "react";
import { Box, Button, Stack, Typography } from "@mui/material";
import { useLocation, useNavigate } from "react-router-dom";
import ReportProblemIcon from "@mui/icons-material/esm/ReportProblemOutlined";

interface Props {
  children: ReactNode;
  /**
   * Changing this clears the caught error. Passed the current pathname by
   * `RouteErrorBoundary`, so navigating away from a broken page recovers
   * instead of leaving the boundary latched on the whole session.
   */
  resetKey?: string;
  /** Rendered instead of the default panel. */
  fallback?: (error: Error, reset: () => void) => ReactNode;
}

interface State {
  error: Error | null;
  resetKey?: string;
}

/**
 * Catches render-time exceptions so one bad field does not take the whole app
 * to a white screen.
 *
 * React unmounts the entire tree when a render throws and nothing catches it —
 * no chrome, no navigation, no way back except a manual URL edit. That is what
 * happened when `initials()` met an undefined name: an unrecoverable blank page
 * that survived a refresh. A boundary turns the same class of bug into a panel
 * with a way out.
 *
 * Deliberately a class: `componentDidCatch` has no hook equivalent.
 */
export class ErrorBoundary extends Component<Props, State> {
  state: State = { error: null };

  static getDerivedStateFromError(error: Error): Partial<State> {
    return { error };
  }

  static getDerivedStateFromProps(props: Props, state: State): Partial<State> | null {
    if (state.error && props.resetKey !== state.resetKey) {
      return { error: null, resetKey: props.resetKey };
    }
    if (props.resetKey !== state.resetKey) {
      return { resetKey: props.resetKey };
    }
    return null;
  }

  componentDidCatch(error: Error, info: ErrorInfo): void {
    // The console is the only sink today. When error reporting is wired up,
    // this is the one place it needs to go.
    console.error("Unhandled render error:", error, info.componentStack);
  }

  private reset = (): void => this.setState({ error: null });

  render(): ReactNode {
    const { error } = this.state;
    if (!error) return this.props.children;

    if (this.props.fallback) return this.props.fallback(error, this.reset);

    return <ErrorPanel error={error} onRetry={this.reset} />;
  }
}

function ErrorPanel({ error, onRetry }: { error: Error; onRetry: () => void }) {
  const navigate = useNavigate();

  return (
    <Box
      sx={{
        display: "grid",
        placeItems: "center",
        minHeight: 420,
        p: 3,
      }}
    >
      <Box
        sx={{
          maxWidth: 520,
          width: "100%",
          textAlign: "center",
          p: 4,
          borderRadius: 2,
          border: 1,
          borderColor: "divider",
          bgcolor: "background.paper",
        }}
      >
        <Box
          sx={{
            width: 64,
            height: 64,
            borderRadius: "50%",
            bgcolor: "rgba(198,40,40,0.08)",
            color: "error.main",
            display: "grid",
            placeItems: "center",
            mx: "auto",
            mb: 2,
          }}
        >
          <ReportProblemIcon sx={{ fontSize: 32 }} />
        </Box>

        <Typography
          sx={{
            fontFamily: '"Albert Sans", sans-serif',
            fontSize: 18,
            fontWeight: 700,
            mb: 0.5,
          }}
        >
          This page could not be displayed
        </Typography>
        <Typography sx={{ fontSize: 13.5, color: "text.secondary", mb: 2, lineHeight: 1.6 }}>
          An error occurred while displaying this page. No data has been lost. Try again, or return
          to the dashboard. If the problem persists, report it to your administrator with details of
          the action being performed.
        </Typography>

        {/* The message, not the stack: enough for a support call to be useful,
            not so much that it reads as a crash dump to a district officer. */}
        <Box
          sx={{
            p: 1.5,
            mb: 2.5,
            borderRadius: 1.5,
            bgcolor: "rgba(28,43,31,0.04)",
            border: 1,
            borderColor: "divider",
            fontFamily: "monospace",
            fontSize: 12,
            color: "text.secondary",
            wordBreak: "break-word",
            textAlign: "left",
          }}
        >
          {error.message || "Unknown error"}
        </Box>

        <Stack direction="row" spacing={1} justifyContent="center">
          <Button variant="contained" size="small" onClick={onRetry}>
            Try again
          </Button>
          <Button
            variant="outlined"
            size="small"
            color="inherit"
            onClick={() => {
              onRetry();
              navigate("/dashboard");
            }}
            sx={{ borderColor: "divider" }}
          >
            Back to dashboard
          </Button>
          <Button size="small" color="inherit" onClick={() => window.location.reload()}>
            Reload
          </Button>
        </Stack>
      </Box>
    </Box>
  );
}

/**
 * Route-scoped boundary: resets itself whenever the path changes, so a crash on
 * one page never traps the user on every other page too.
 */
export function RouteErrorBoundary({ children }: { children: ReactNode }) {
  const { pathname } = useLocation();
  return <ErrorBoundary resetKey={pathname}>{children}</ErrorBoundary>;
}

export default ErrorBoundary;
