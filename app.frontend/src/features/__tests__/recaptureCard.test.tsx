import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import RecaptureCard from "../farmers/components/RecaptureCard";
import * as farmersApi from "../farmers/api";

function show(canAllow = true) {
  render(
    <ThemeProvider theme={theme}>
      <RecaptureCard farmerId="far-1" canAllow={canAllow} />
    </ThemeProvider>,
  );
}

beforeEach(() => {
  vi.restoreAllMocks();
});

describe("Recapture on the farmer page", () => {
  it("allows the parts ticked, with a reason", async () => {
    vi.spyOn(farmersApi, "getRecaptureTrail").mockResolvedValue({ active: null, permits: [], revisions: [] });
    const allow = vi.spyOn(farmersApi, "allowRecapture").mockResolvedValue({} as farmersApi.RecapturePermit);
    show();

    fireEvent.click(await screen.findByRole("button", { name: "Allow recapture" }));
    fireEvent.click(screen.getByText("Details"));
    fireEvent.click(screen.getByText("Photo"));
    fireEvent.change(screen.getByLabelText("What was wrong"), { target: { value: "Photo of the wrong person" } });
    const buttons = screen.getAllByRole("button", { name: "Allow recapture" });
    fireEvent.click(buttons[buttons.length - 1]);

    await waitFor(() => expect(allow).toHaveBeenCalledWith("far-1", ["DETAILS", "PHOTO"], "Photo of the wrong person"));
  });

  it("lists what changed, old beside new, and who did it", async () => {
    vi.spyOn(farmersApi, "getRecaptureTrail").mockResolvedValue({
      active: null,
      permits: [{ id: "p-1", reason: "Name typed wrong" } as farmersApi.RecapturePermit],
      revisions: [
        {
          id: "r-1",
          part: "DETAILS",
          source: "HANDSET",
          device: "TECNO KI5",
          changes: { full_name: ["Lemson Ziwa", "Lemson Ziwa Banda"] },
          permit_id: "p-1",
          by: "Linda",
          at: "2026-11-18T08:00:00Z",
        },
      ],
    });
    show(false);

    expect(await screen.findByText("Lemson Ziwa Banda")).toBeInTheDocument();
    expect(screen.getByText("Lemson Ziwa")).toBeInTheDocument();
    expect(screen.getByText("Why: Name typed wrong")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Allow recapture" })).toBeNull();
  });
});
