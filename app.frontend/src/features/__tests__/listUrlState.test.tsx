import { describe, expect, it } from "vitest";
import { act, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, useLocation } from "react-router-dom";
import { useListUrlState } from "../../lib/useListUrlState";
import RowActions from "../../components/resource/RowActions";

function Probe() {
  const state = useListUrlState(25);
  const location = useLocation();
  return (
    <div>
      <span data-testid="search">{state.search}</span>
      <span data-testid="filters">{JSON.stringify(state.filters)}</span>
      <span data-testid="page">{state.paginationModel.page}</span>
      <span data-testid="size">{state.paginationModel.pageSize}</span>
      <span data-testid="url">{location.search}</span>
      <button onClick={() => state.setSearch("banda")}>search</button>
      <button onClick={() => state.setPaginationModel({ page: 4, pageSize: 50 })}>page</button>
      <button onClick={() => state.setFilters({ gender: "F", on_list: "to_check" })}>filter</button>
    </div>
  );
}

function at(url: string) {
  return render(
    <MemoryRouter initialEntries={[url]}>
      <Probe />
    </MemoryRouter>,
  );
}

describe("A list's place, kept in the address", () => {
  it("reads the search, filters and page it was opened with", () => {
    at("/farmers?q=phiri&f_gender=F&page=3&per_page=50&entry=keep");

    expect(screen.getByTestId("search").textContent).toBe("phiri");
    expect(JSON.parse(screen.getByTestId("filters").textContent ?? "{}")).toEqual({ gender: "F" });
    expect(screen.getByTestId("page").textContent).toBe("2");
    expect(screen.getByTestId("size").textContent).toBe("50");
  });

  it("goes back to the first page on a new search, and leaves other keys alone", () => {
    at("/farmers?page=3&entry=keep");

    act(() => {
      fireEvent.click(screen.getByText("search"));
    });

    const url = new URLSearchParams(screen.getByTestId("url").textContent ?? "");
    expect(url.get("q")).toBe("banda");
    expect(url.get("page")).toBeNull();
    expect(url.get("entry")).toBe("keep");
  });

  it("writes the page and filters it is given", () => {
    at("/farmers");

    act(() => {
      fireEvent.click(screen.getByText("page"));
    });
    let url = new URLSearchParams(screen.getByTestId("url").textContent ?? "");
    expect(url.get("page")).toBe("5");
    expect(url.get("per_page")).toBe("50");

    act(() => {
      fireEvent.click(screen.getByText("filter"));
    });
    url = new URLSearchParams(screen.getByTestId("url").textContent ?? "");
    expect(url.get("f_gender")).toBe("F");
    expect(url.get("f_on_list")).toBe("to_check");
    expect(url.get("page")).toBeNull();
  });
});

describe("Row actions", () => {
  it("are real links where they go to a page, so they open in a new tab", () => {
    render(
      <MemoryRouter>
        <RowActions actions={[{ key: "view", label: "View", to: "/farmers/abc" }, { key: "delete", label: "Delete", onClick: () => undefined }]} />
      </MemoryRouter>,
    );

    expect(screen.getByText("View").getAttribute("href")).toBe("/farmers/abc");
    expect(screen.getByText("Delete").getAttribute("href")).toBe("#");
  });
});
