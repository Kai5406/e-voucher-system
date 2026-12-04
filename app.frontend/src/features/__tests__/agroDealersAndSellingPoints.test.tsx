import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import SupplierForm from "../suppliers/components/SupplierForm";
import SuppliersListPage from "../suppliers/pages/SuppliersListPage";
import { listDealers } from "../dealers/api";
import { listSuppliers } from "../suppliers/api";
import type { AgroDealerRecord } from "../dealers/types";

vi.mock("../dealers/api", () => ({ listDealers: vi.fn() }));
vi.mock("../suppliers/api", () => ({ listSuppliers: vi.fn(), deleteSupplier: vi.fn() }));
vi.mock("../../context/AuthContext", () => ({ useAuth: () => ({ can: () => true }) }));

function point(id: string, name: string, user: string | null): AgroDealerRecord {
  return {
    id,
    shop_code: `AD-${id}`,
    shop_name: name,
    owner_name: "SFFRFM",
    district_id: null,
    district: null,
    epa_id: null,
    epa: null,
    gps_lat: null,
    gps_lng: null,
    device_type: "SMARTPHONE",
    accreditation_status: "ACCREDITED",
    user_id: user ? `u-${id}` : null,
    user: user ? { id: `u-${id}`, name: user, email: "x@example.test" } : undefined,
    created_at: "",
    updated_at: "",
  };
}

function wrap(node: React.ReactNode) {
  return render(
    <ThemeProvider theme={theme}>
      <MemoryRouter>{node}</MemoryRouter>
    </ThemeProvider>,
  );
}

beforeEach(() => {
  vi.mocked(listDealers).mockResolvedValue([
    point("1", "SFFRFM", "Patrick Jackson"),
    point("2", "SFFRFM Balaka Boma", "Chancy Khwekhwere"),
  ]);
  vi.mocked(listSuppliers).mockResolvedValue([
    { id: "s1", code: "SFFRFM", name: "Smallholder Fund", is_active: true, selling_points_count: 2, created_at: "", updated_at: "" },
  ]);
});

describe("Agro-dealers over selling points", () => {
  it("saves an agro-dealer with the selling points picked, code in capitals", async () => {
    const onSubmit = vi.fn(async () => undefined);
    wrap(
      <SupplierForm
        defaultValues={{ code: "sffrfm", name: "SFFRFM", is_active: true, selling_point_ids: ["2"] }}
        submitLabel="Save"
        onSubmit={onSubmit}
      />,
    );

    // The picked point shows by name, with its user in the list.
    expect(await screen.findByText("SFFRFM Balaka Boma")).toBeInTheDocument();
    fireEvent.change(screen.getByPlaceholderText("Smallholder Farmers Fertilizer Revolving Fund of Malawi"), {
      target: { value: "SFFRFM Ltd" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Save" }));

    await waitFor(() =>
      expect(onSubmit).toHaveBeenCalledWith({
        code: "SFFRFM",
        name: "SFFRFM Ltd",
        is_active: true,
        selling_point_ids: ["2"],
      }),
    );
  });

  it("lists each agro-dealer with its number of selling points", async () => {
    wrap(<SuppliersListPage />);

    expect(await screen.findByText("Smallholder Fund")).toBeInTheDocument();
    expect(screen.getByText("2")).toBeInTheDocument();
  });
});
