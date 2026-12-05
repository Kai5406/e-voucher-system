import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import VerificationDashboard from "../../dashboards/verification/VerificationDashboard";
import * as dashboardsApi from "../../dashboards/api";

// The grid chart needs a real layout; the rest of the chart kit renders as is.
vi.mock("../../components/charts", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../../components/charts")>()),
  BarChart: () => null,
}));

const balaka = {
  district_id: "d-1",
  district: "Balaka",
  list_lines: 10024,
  list_found: 5012,
  coverage: 50,
  verified: 5600,
  on_list: 5012,
  to_check: 500,
  not_on_list: 88,
  fingers_complete: 5400,
  fingers_none: 40,
  no_photo: 2,
  today: 310,
};

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(dashboardsApi, "getVerificationSummary").mockResolvedValue({
    districts: [balaka],
    totals: { ...balaka },
    daily: [{ date: "2026-11-16", count: 310 }],
    fingers_required: 3,
  });
});

describe("Verification dashboard", () => {
  it("shows coverage of the list and each district's numbers", async () => {
    render(
      <ThemeProvider theme={theme}>
        <MemoryRouter>
          <VerificationDashboard />
        </MemoryRouter>
      </ThemeProvider>,
    );

    expect(await screen.findByText("Balaka")).toBeInTheDocument();
    expect(screen.getAllByText("50%").length).toBeGreaterThan(0);
    expect(screen.getByText("5,012 of 10,024 lines")).toBeInTheDocument();
    expect(screen.getByText("310 today")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Open the list" }).getAttribute("href")).toBe("/farmers?f_on_list=to_check");
    // The list breakdown says what each colour means, in words.
    expect(screen.getByRole("img", { name: /Verified people against the PMU list: On the list 5,012/ })).toBeInTheDocument();
    expect(screen.getByText("Not on the list")).toBeInTheDocument();
  });
});
