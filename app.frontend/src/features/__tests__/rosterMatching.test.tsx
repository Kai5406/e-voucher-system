import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import RosterMatchingPage from "../roster-matching/pages/RosterMatchingPage";
import * as matchingApi from "../roster-matching/api";
import type { RosterEntry } from "../roster/types";

const permissions = { decide: true };

vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: (p: string) => (p === "roster.match" ? permissions.decide : p !== "farmers.view_photo") }),
}));

function wrap(node: React.ReactNode) {
  return (
    <ThemeProvider theme={theme}>
      <MemoryRouter>{node}</MemoryRouter>
    </ThemeProvider>
  );
}

const entry = {
  id: "line-1",
  label: "BLK007-0001 · Jane Banda",
  serial: "0001",
  name: "Jane Banda",
  national_id: "RSR5GC4S",
  gender: "F",
  fo_code: "BLK007",
  fo_name: "Tigwirizane",
  section_name: "Bazale",
} as RosterEntry;

const page: matchingApi.QueuePage = {
  data: [
    {
      farmer: {
        id: "far-1",
        farmer_code: "F-1",
        full_name: "Jane Banda",
        national_id: "R5R5GC4S",
        gender: "F",
        age: 40,
        has_photo: true,
        created_at: "2026-11-01T10:00:00Z",
        group: { id: "g-1", name: "Tigwirizane", group_code: "BLK007" },
      },
      candidates: [{ score: 140, reasons: ["Name matches exactly", "Same FO"], entry }],
    },
  ],
  meta: { current_page: 1, last_page: 1, total: 1, checked: 0 },
};

beforeEach(() => {
  vi.restoreAllMocks();
  permissions.decide = true;
  vi.spyOn(matchingApi, "matchingQueue").mockResolvedValue(page);
});

describe("Matching", () => {
  it("shows the farmer beside the lines that might be theirs", async () => {
    render(wrap(<RosterMatchingPage />));

    expect(await screen.findByText("Possible lines on the PMU list")).toBeTruthy();
    expect(screen.getByText("Name matches exactly")).toBeTruthy();
    expect(screen.getByText("1 to match")).toBeTruthy();
  });

  it("confirms a match only with a reason, sent with the line", async () => {
    const confirm = vi.spyOn(matchingApi, "confirmMatch").mockResolvedValue();
    render(wrap(<RosterMatchingPage />));

    fireEvent.click(await screen.findByRole("button", { name: /This is them/ }));
    fireEvent.click(screen.getByRole("button", { name: "Confirm match" }));

    await waitFor(() => expect(confirm).toHaveBeenCalled());
    expect(confirm.mock.calls[0][0]).toBe("far-1");
    expect(confirm.mock.calls[0][1]).toBe("line-1");
    expect(confirm.mock.calls[0][2]).toContain("name matches exactly");
  });

  it("hides the decisions from someone who may only look", async () => {
    permissions.decide = false;
    render(wrap(<RosterMatchingPage />));

    await screen.findByText("Possible lines on the PMU list");
    expect(screen.queryByRole("button", { name: /This is them/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Not on the list/ })).toBeNull();
  });
});
