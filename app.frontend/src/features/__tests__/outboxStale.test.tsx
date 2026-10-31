import { describe, expect, it } from "vitest";
import { render, screen } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import { OutboxStateChip } from "../notifications/components/StatusChips";

function wrap(node: React.ReactNode) {
  return <ThemeProvider theme={theme}>{node}</ThemeProvider>;
}

/**
 * How the console talks about a message that was retired for being too old.
 *
 * The wording matters more than it looks. An operator who reads "stale" as a
 * failure goes hunting for a broken gateway; one who reads it as nothing at
 * all misses that SMS has been switched off for two months. It has to land as
 * "the system decided this correctly, and the count is telling you something".
 */
describe("the too-old-to-send state", () => {
  it("is amber, not red — the system made this call on purpose", () => {
    render(wrap(<OutboxStateChip state="STALE" label="Expired before sending" />));

    const chip = screen.getByText("Expired before sending");
    expect(chip).toBeInTheDocument();
    // MuiChip puts the tone in a class; error would send somebody looking for
    // a fault that is not there.
    expect(chip.closest(".MuiChip-root")?.className).toContain("Warning");
    expect(chip.closest(".MuiChip-root")?.className).not.toContain("Error");
  });

  it("explains why retrying is not offered", () => {
    render(wrap(<OutboxStateChip state="STALE" />));

    // The tooltip text is the whole explanation, and it has to say both halves:
    // what happened, and that a pile of these means the gateway was off.
    const chip = screen.getByText("STALE");
    const tip = chip.closest("[aria-label]")?.getAttribute("aria-label") ?? "";
    const title = chip.closest("[title]")?.getAttribute("title") ?? "";
    expect(`${tip}${title}`.toLowerCase()).toContain("no longer current");
  });

  it("renders every outbox state the backend can send", () => {
    // A state the backend has and the console does not would render as an
    // undefined tone and throw in the tooltip map.
    const states = [
      "PENDING",
      "SENDING",
      "SENT",
      "FAILED",
      "EXHAUSTED",
      "CANCELLED",
      "UNREACHABLE",
      "STALE",
    ] as const;

    states.forEach((state) => {
      const { unmount } = render(wrap(<OutboxStateChip state={state} />));
      expect(screen.getByText(state)).toBeInTheDocument();
      unmount();
    });
  });
});
