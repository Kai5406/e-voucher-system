import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { render, screen } from "@testing-library/react";
import { BrowserRouter } from "react-router-dom";
import { ThemeProvider } from "@mui/material";
import { ErrorBoundary } from "../ErrorBoundary";
import { theme } from "../../theme";

function Boom(): never {
  throw new Error("Cannot read properties of undefined (reading 'split')");
}

function renderBoundary(ui: React.ReactNode, resetKey?: string) {
  return render(
    <ThemeProvider theme={theme}>
      <BrowserRouter>
        <ErrorBoundary resetKey={resetKey}>{ui}</ErrorBoundary>
      </BrowserRouter>
    </ThemeProvider>,
  );
}

describe("ErrorBoundary", () => {
  // React logs the caught error itself; silence it so a passing run is not
  // full of red that looks like a failure.
  beforeEach(() => {
    vi.spyOn(console, "error").mockImplementation(() => {});
  });
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("renders children when nothing throws", () => {
    renderBoundary(<p>All good</p>);
    expect(screen.getByText("All good")).toBeInTheDocument();
  });

  it("shows a recoverable panel instead of a blank page when a child throws", () => {
    renderBoundary(<Boom />);

    expect(screen.getByText(/this page could not be displayed/i)).toBeInTheDocument();
    // The message is surfaced so a support call has something to go on.
    expect(screen.getByText(/reading 'split'/)).toBeInTheDocument();
    // And there is always a way out — the thing a white screen does not give you.
    expect(screen.getByRole("button", { name: /back to dashboard/i })).toBeInTheDocument();
  });

  it("clears the error when the reset key changes", () => {
    const { rerender } = renderBoundary(<Boom />, "/vouchers");
    expect(screen.getByText(/this page could not be displayed/i)).toBeInTheDocument();

    // Navigating away must recover: otherwise one broken page latches the
    // boundary and every other page looks broken too.
    rerender(
      <ThemeProvider theme={theme}>
        <BrowserRouter>
          <ErrorBoundary resetKey="/farmers">
            <p>Farmers</p>
          </ErrorBoundary>
        </BrowserRouter>
      </ThemeProvider>,
    );

    expect(screen.getByText("Farmers")).toBeInTheDocument();
    expect(screen.queryByText(/this page could not be displayed/i)).not.toBeInTheDocument();
  });
});
