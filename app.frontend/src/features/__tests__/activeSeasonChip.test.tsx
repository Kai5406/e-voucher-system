import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import ActiveSeasonChip from "../../layouts/ActiveSeasonChip";
import { listSeasons } from "../seasons/api";
import type { SeasonRecord } from "../seasons/types";

vi.mock("../seasons/api", () => ({ listSeasons: vi.fn() }));
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ user: { office: { id: "office-1" } } }),
}));

const listSeasonsMock = vi.mocked(listSeasons);

function season(name: string, isActive: boolean): SeasonRecord {
  return {
    id: name,
    name,
    year: 2026,
    starts_at: null,
    ends_at: null,
    is_active: isActive,
    created_at: "",
    updated_at: "",
  };
}

function renderChip() {
  return render(
    <MemoryRouter>
      <ActiveSeasonChip />
    </MemoryRouter>,
  );
}

beforeEach(() => {
  listSeasonsMock.mockReset();
});

describe("Active season in the top bar", () => {
  it("shows the season that is active on the server, not a fixed label", async () => {
    listSeasonsMock.mockResolvedValue([season("2025/26", false), season("2026/27", true)]);
    renderChip();

    expect(await screen.findByText("2026/27 Season")).toBeInTheDocument();
    expect(screen.queryByText("2025/26 Season")).not.toBeInTheDocument();
  });

  it("says so when no season is active", async () => {
    listSeasonsMock.mockResolvedValue([season("2025/26", false)]);
    renderChip();

    expect(await screen.findByText("No active season")).toBeInTheDocument();
  });

  it("shows nothing when the seasons cannot be read", async () => {
    listSeasonsMock.mockRejectedValue(new Error("403"));
    const { container } = renderChip();

    await vi.waitFor(() => expect(listSeasonsMock).toHaveBeenCalled());
    expect(container).toBeEmptyDOMElement();
  });
});
