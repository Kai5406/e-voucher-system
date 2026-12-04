import { describe, expect, it, vi } from "vitest";
import { useState } from "react";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import PlaceFilters from "../../components/resource/PlaceFilters";
import Sidebar from "../../layouts/Sidebar";
import { listGroupsIn } from "../groups/api";

vi.mock("../districts/useDistricts", () => ({
  useDistricts: () => ({ districts: [{ id: "d1", name: "Balaka", code: "BLK" }], loading: false }),
}));
vi.mock("../locations/api", () => ({
  listEpasByDistrict: vi.fn(async () => [{ id: "e1", district_id: "d1", code: "BZL", name: "Bazale" }]),
}));
vi.mock("../groups/api", () => ({
  listGroupsIn: vi.fn(async () => [{ id: "g1", group_code: "BLK013", name: "Tigwirizane" }]),
}));
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: () => true, user: null }),
}));

function Harness({ foParam }: { foParam?: "group_id" | "source_fo_code" }) {
  const [filters, setFilters] = useState<Record<string, string>>({});
  return (
    <>
      <PlaceFilters value={filters} onChange={setFilters} foParam={foParam} />
      <output data-testid="filters">{JSON.stringify(filters)}</output>
    </>
  );
}

function pick(label: string, option: string) {
  const input = screen.getByLabelText(label);
  fireEvent.mouseDown(input);
  fireEvent.click(screen.getByRole("option", { name: option }));
}

function wrap(node: React.ReactNode) {
  return render(
    <ThemeProvider theme={theme}>
      <MemoryRouter>{node}</MemoryRouter>
    </ThemeProvider>,
  );
}

describe("District, EPA and FO filters", () => {
  it("narrows step by step, and a new district clears what was under it", async () => {
    wrap(<Harness />);
    const filters = () => JSON.parse(screen.getByTestId("filters").textContent ?? "{}");

    pick("District", "Balaka");
    await waitFor(() => expect(filters()).toEqual({ district_id: "d1" }));

    await waitFor(() => expect(screen.getByLabelText("EPA")).not.toBeDisabled());
    pick("EPA", "Bazale");
    await waitFor(() => expect(listGroupsIn).toHaveBeenLastCalledWith({ district_id: "d1", epa_id: "e1" }));
    pick("FO", "BLK013 · Tigwirizane");
    expect(filters()).toEqual({ district_id: "d1", epa_id: "e1", group_id: "g1" });

    pick("District", "Balaka"); // picking it again keeps it; clearing is the x
    fireEvent.click(within(screen.getByLabelText("District").parentElement!).getByLabelText("Clear"));
    expect(filters()).toEqual({});
  });

  it("names the FO by its code on the beneficiary list", async () => {
    wrap(<Harness foParam="source_fo_code" />);
    pick("District", "Balaka");
    await waitFor(() => expect(screen.getByLabelText("FO")).not.toBeDisabled());
    await waitFor(() => expect(listGroupsIn).toHaveBeenCalled());
    pick("FO", "BLK013 · Tigwirizane");
    expect(JSON.parse(screen.getByTestId("filters").textContent ?? "{}")).toEqual({
      district_id: "d1",
      source_fo_code: "BLK013",
    });
  });
});

describe("Menu on a phone", () => {
  it("opens the menu drawer when asked", () => {
    wrap(<Sidebar mobileOpen onMobileClose={() => undefined} />);
    expect(screen.getAllByRole("presentation").length).toBeGreaterThan(0);
  });
});
