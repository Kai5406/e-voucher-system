import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import OverviewDashboard from "../../dashboards/overview/OverviewDashboard";
import * as dashboardsApi from "../../dashboards/api";

vi.mock("../../components/charts", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../../components/charts")>()),
  BarChart: () => null,
}));

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(dashboardsApi, "getStats").mockResolvedValue({
    registered_farmers: 1000,
    total_groups: 40,
    vouchers_issued: 200,
    vouchers_redeemed: 50,
    redemption_rate: 25,
  });
  vi.spyOn(dashboardsApi, "getBreakdowns").mockResolvedValue({
    farmers_by_gender: { F: 620, M: 380 },
    redeemed_by_gender: { F: 30, M: 30 },
    voucher_status: { ISSUED: 140, REDEEMED: 50, PARTIALLY_REDEEMED: 10 },
    voucher_types: { FERTILIZER: 200 },
    groups_by_district: [{ district: "Balaka", count: 40 }],
    validation_status: { VALIDATED: 800, PENDING: 150, REJECTED: 50 },
    allocation_status: { FULL: 100, PARTIAL: 20, NONE: 680 },
  });
});

describe("Overview dashboard", () => {
  it("counts every voucher state, with its meaning in words", async () => {
    render(
      <ThemeProvider theme={theme}>
        <MemoryRouter>
          <OverviewDashboard />
        </MemoryRouter>
      </ThemeProvider>,
    );

    // Partly redeemed was dropped from the old donut.
    expect(await screen.findByText("Partly redeemed")).toBeInTheDocument();
    expect(screen.getByRole("img", { name: /Vouchers by status: Redeemed 50 \(25%\), Partly redeemed 10 \(5%\)/ })).toBeInTheDocument();
    expect(screen.getByText("800 validated · 80%")).toBeInTheDocument();
    expect(screen.getByText("150 not yet redeemed")).toBeInTheDocument();
    // A low rate is flagged, and its meter says so to a screen reader too.
    expect(screen.getByRole("meter", { name: "Redemption rate" })).toHaveAttribute("aria-valuenow", "25");
    // Women's share in the middle of each gender donut: 62% registered, half of those who collected.
    expect(screen.getAllByText("62%")).toHaveLength(2); // the middle, and the Women row
    expect(screen.getByText("1,000 people")).toBeInTheDocument();
    expect(screen.getByText("60 people")).toBeInTheDocument();
  });

  it("says so when the figures cannot load", async () => {
    vi.spyOn(dashboardsApi, "getStats").mockRejectedValue(new Error("down"));
    render(
      <ThemeProvider theme={theme}>
        <MemoryRouter>
          <OverviewDashboard />
        </MemoryRouter>
      </ThemeProvider>,
    );
    expect(await screen.findByText(/could not be loaded/)).toBeInTheDocument();
  });
});
