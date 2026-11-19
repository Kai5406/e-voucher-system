import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import { ToastProvider } from "../../lib/toast";
import RedemptionPortalPage from "../redemptions/pages/RedemptionPortalPage";
import * as portalApi from "../redemptions/portal/api";
import * as dealersApi from "../dealers/api";
import type { AgroDealerRecord } from "../dealers/types";
import type { DealerDashboard } from "../redemptions/portal/types";

vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ user: { id: "u-admin", name: "System Admin", email: "admin@example.test" } }),
}));

function shop(id: string, name: string, status: string): AgroDealerRecord {
  return {
    id,
    shop_name: name,
    shop_code: `AD-${id}`,
    district: { id: "d1", name: "Lilongwe" },
    accreditation_status: status,
  } as unknown as AgroDealerRecord;
}

function dashboard(over: Partial<DealerDashboard>): DealerDashboard {
  return {
    dealer: null,
    unlinked: false,
    picks_shop: true,
    today: { count: 0, vouchers: 0, by_package_type: {} },
    recent: [],
    ...over,
  } as DealerDashboard;
}

function renderPortal() {
  render(
    <ThemeProvider theme={theme}>
      <ToastProvider>
        <MemoryRouter>
          <RedemptionPortalPage />
        </MemoryRouter>
      </ToastProvider>
    </ThemeProvider>,
  );
}

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(dealersApi, "listDealers").mockResolvedValue([
    shop("s1", "Kanengo Agro", "ACCREDITED"),
    shop("s2", "Revoked Shop", "REVOKED"),
  ]);
});

describe("The Redemption Portal for the system admin", () => {
  it("asks for the shop first, and offers only accredited shops", async () => {
    const dash = vi.spyOn(portalApi, "getDealerDashboard").mockResolvedValue(dashboard({}));
    renderPortal();

    const field = await screen.findByLabelText("Shop");
    expect(screen.queryByPlaceholderText("V-XXXXXXXX")).not.toBeInTheDocument();

    fireEvent.mouseDown(field);
    expect(await screen.findByText(/Kanengo Agro/)).toBeInTheDocument();
    expect(screen.queryByText(/Revoked Shop/)).not.toBeInTheDocument();

    fireEvent.click(screen.getByText(/Kanengo Agro/));
    await waitFor(() => expect(dash).toHaveBeenLastCalledWith("s1"));
    expect(await screen.findByPlaceholderText("V-XXXXXXXX")).toBeInTheDocument();
  });

  it("shows no picker to a dealer, whose shop is their own", async () => {
    vi.spyOn(portalApi, "getDealerDashboard").mockResolvedValue(
      dashboard({
        picks_shop: false,
        dealer: { id: "s1", shop_name: "Kanengo Agro", shop_code: "AD-s1", district: "Lilongwe", accreditation_status: "ACCREDITED" },
      }),
    );
    renderPortal();

    expect(await screen.findByPlaceholderText("V-XXXXXXXX")).toBeInTheDocument();
    expect(screen.queryByLabelText("Shop")).not.toBeInTheDocument();
  });
});
