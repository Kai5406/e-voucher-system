import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useState } from "react";
import { fireEvent, render, screen, within } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import type { GridColDef } from "@mui/x-data-grid";
import { theme } from "../../theme";
import ResourceTable from "../../components/resource/ResourceTable";
import RowActions from "../../components/resource/RowActions";
import { ActiveFilters, FilterButton } from "../../components/resource/TableFilters";
import type { FilterDef } from "../../components/resource/FilterChips";

type Row = { id: string; name: string; district: string };
const rows: Row[] = [
  { id: "1", name: "Grace Mwale", district: "Balaka" },
  { id: "2", name: "John Phiri", district: "Lilongwe" },
];
const columns: GridColDef<Row>[] = [
  { field: "name", headerName: "Name", flex: 1 },
  { field: "district", headerName: "District", width: 140 },
];
const FILTERS: FilterDef[] = [
  { key: "gender", label: "Gender", options: [{ value: "F", label: "Female" }, { value: "M", label: "Male" }] },
];

function wrap(node: React.ReactNode) {
  return render(
    <ThemeProvider theme={theme}>
      <MemoryRouter>{node}</MemoryRouter>
    </ThemeProvider>,
  );
}

function setPhone(isPhone: boolean) {
  window.matchMedia = vi.fn().mockImplementation((query: string) => ({
    matches: isPhone && query.includes("max-width"),
    media: query,
    onchange: null,
    addListener: vi.fn(),
    removeListener: vi.fn(),
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    dispatchEvent: vi.fn(),
  }));
}

beforeEach(() => {
  window.localStorage.clear();
  setPhone(false);
});
afterEach(() => setPhone(false));

// The data grid renders slowly when the whole suite runs at once.
describe("The shared table", { timeout: 30000 }, () => {
  it("hides a column from the column menu and remembers it", () => {
    const { unmount } = wrap(<ResourceTable<Row> rows={rows} columns={columns} toolbar={<span>tools</span>} tableId="t1" fillHeight={false} />);

    fireEvent.click(screen.getByRole("button", { name: "Columns and row height" }));
    fireEvent.click(within(screen.getByRole("menu")).getByText("District"));

    expect(JSON.parse(window.localStorage.getItem("table:t1") ?? "{}").hidden).toEqual(["district"]);
    unmount();

    wrap(<ResourceTable<Row> rows={rows} columns={columns} toolbar={<span>tools</span>} tableId="t1" fillHeight={false} />);
    expect(screen.queryByRole("columnheader", { name: "District" })).not.toBeInTheDocument();
    expect(screen.getByRole("columnheader", { name: "Name" })).toBeInTheDocument();
  });

  it("shows the bulk bar only while it is given", () => {
    const { rerender } = wrap(<ResourceTable<Row> rows={rows} columns={columns} fillHeight={false} />);
    expect(screen.queryByRole("region", { name: "Actions for the selected rows" })).not.toBeInTheDocument();

    rerender(
      <ThemeProvider theme={theme}>
        <MemoryRouter>
          <ResourceTable<Row> rows={rows} columns={columns} fillHeight={false} bulkBar={<span>2 selected</span>} />
        </MemoryRouter>
      </ThemeProvider>,
    );
    expect(screen.getByRole("region", { name: "Actions for the selected rows" })).toHaveTextContent("2 selected");
  });

  it("draws one card per row on a phone, with the column labels", () => {
    setPhone(true);
    wrap(<ResourceTable<Row> rows={rows} columns={columns} />);

    const cards = screen.getAllByRole("listitem");
    expect(cards).toHaveLength(2);
    expect(within(cards[0]).getByText("Grace Mwale")).toBeInTheDocument();
    expect(within(cards[0]).getByText("District")).toBeInTheDocument();
    expect(within(cards[0]).getByText("Balaka")).toBeInTheDocument();
    expect(screen.getByText("1–2 of 2")).toBeInTheDocument();
  });
});

describe("Filters in the toolbar", () => {
  function Harness() {
    const [value, setValue] = useState<Record<string, string>>({ district_id: "d1" });
    return (
      <>
        <FilterButton filters={FILTERS} value={value} onChange={setValue} />
        <ActiveFilters
          filters={FILTERS}
          value={value}
          onChange={setValue}
          labels={{ district_id: "District" }}
          describe={() => "Balaka"}
        />
      </>
    );
  }

  it("picks a filter in the panel and removes it from its pill", () => {
    wrap(<Harness />);
    expect(screen.getByText("Balaka")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: /filters/i }));
    fireEvent.click(within(screen.getByRole("dialog", { name: "Filters" })).getByText("Female"));
    expect(screen.getByText("Female", { selector: "span:not(.MuiChip-label)" })).toBeInTheDocument();

    fireEvent.click(screen.getByLabelText("Remove District filter"));
    expect(screen.queryByText("Balaka")).not.toBeInTheDocument();
  });
});

describe("Row actions", () => {
  it("folds the extra actions into a More menu", () => {
    const remove = vi.fn();
    wrap(
      <RowActions
        actions={[
          { key: "view", label: "View", to: "/x" },
          { key: "edit", label: "Edit", to: "/x/edit" },
          { key: "fp", label: "Fingerprints", to: "/x/fp" },
          { key: "resolve", label: "Resolve", to: "/m" },
          { key: "delete", label: "Delete", tone: "danger", onClick: remove },
        ]}
      />,
    );

    expect(screen.getByText("View")).toBeInTheDocument();
    expect(screen.queryByText("Delete")).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "More actions" }));
    fireEvent.click(screen.getByRole("menuitem", { name: "Delete" }));
    expect(remove).toHaveBeenCalled();
  });

  it("keeps a short list inline", () => {
    wrap(<RowActions actions={[{ key: "a", label: "View", to: "/" }, { key: "b", label: "Edit", to: "/" }, { key: "c", label: "Delete", onClick: () => undefined }, { key: "d", label: "Resolve", to: "/" }]} />);
    expect(screen.queryByRole("button", { name: "More actions" })).not.toBeInTheDocument();
  });
});
