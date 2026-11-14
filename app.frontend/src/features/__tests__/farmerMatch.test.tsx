import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { theme } from "../../theme";
import FarmerMatchPage from "../roster-matching/pages/FarmerMatchPage";
import * as matchingApi from "../roster-matching/api";
import type { RosterEntry } from "../roster/types";

vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: (p: string) => p !== "farmers.view_photo" }),
}));

function renderAt() {
  return render(
    <ThemeProvider theme={theme}>
      <MemoryRouter initialEntries={["/matching/far-1"]}>
        <Routes>
          <Route path="/matching/:farmerId" element={<FarmerMatchPage />} />
        </Routes>
      </MemoryRouter>
    </ThemeProvider>,
  );
}

const entry = {
  id: "line-1",
  label: "BLK007-0001 · Jane Banda",
  serial: "BLK007-0001",
  name: "Jane Banda",
  national_id: "RSR5GC4S",
  match_method_label: "Confirmed at the office",
} as RosterEntry;

const farmer: matchingApi.QueueFarmer = {
  id: "far-1",
  farmer_code: "F-1",
  full_name: "Jane Banda",
  national_id: "R5R5GC4S",
  gender: "F",
  age: 40,
  has_photo: false,
  created_at: "2026-11-14T08:00:00Z",
  group: { id: "g-1", name: "Tigwirizane", group_code: "BLK007" },
};

beforeEach(() => {
  vi.restoreAllMocks();
});

describe("One farmer against the PMU list", () => {
  it("offers this person's possible lines and the not-on-the-list decision", async () => {
    vi.spyOn(matchingApi, "farmerCase").mockResolvedValue({
      farmer,
      status: "TO_CHECK",
      entry: null,
      checked: null,
      candidates: [{ score: 140, reasons: ["Name matches exactly"], entry }],
    });
    const confirm = vi.spyOn(matchingApi, "confirmMatch").mockResolvedValue();
    renderAt();

    expect(await screen.findByText("Possible lines on the PMU list")).toBeTruthy();
    expect(screen.getByRole("button", { name: /Not on the list/ })).toBeTruthy();

    fireEvent.click(screen.getByRole("button", { name: /This is them/ }));
    fireEvent.click(screen.getByRole("button", { name: "Confirm match" }));
    await waitFor(() => expect(confirm).toHaveBeenCalledWith("far-1", "line-1", expect.any(String)));
  });

  it("shows the matched line and no candidates once on the list", async () => {
    vi.spyOn(matchingApi, "farmerCase").mockResolvedValue({
      farmer,
      status: "ON_LIST",
      entry,
      checked: null,
      candidates: [],
    });
    renderAt();

    expect(await screen.findByText(/On the PMU list as BLK007-0001/)).toBeTruthy();
    expect(screen.getByRole("button", { name: /Open the line/ })).toBeTruthy();
    expect(screen.queryByText("Possible lines on the PMU list")).toBeNull();
  });

  it("shows why someone was marked not on the list, and can put them back", async () => {
    vi.spyOn(matchingApi, "farmerCase").mockResolvedValue({
      farmer,
      status: "NOT_ON_LIST",
      entry: null,
      checked: { at: "2026-11-14T09:00:00Z", by: "Linda", note: "Searched the district." },
      candidates: [],
    });
    const reopen = vi.spyOn(matchingApi, "reopenMatch").mockResolvedValue();
    renderAt();

    expect(await screen.findByText(/Reason: Searched the district\./)).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Put back in the queue" }));
    await waitFor(() => expect(reopen).toHaveBeenCalledWith("far-1"));
  });
});
