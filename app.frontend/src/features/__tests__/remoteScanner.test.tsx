import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import RemoteScannerPage from "../remote-scanner/pages/RemoteScannerPage";
import * as remoteApi from "../remote-scanner/api";
import * as bridge from "../../lib/scannerBridge";

function wrap(node: React.ReactNode) {
  return (
    <ThemeProvider theme={theme}>
      <MemoryRouter>{node}</MemoryRouter>
    </ThemeProvider>
  );
}

const ready: bridge.BridgeStatus = {
  reader: "READY",
  detail: null,
  deviceModel: "DEV_UNKNOWN (0)",
  deviceSerial: "H39260503241",
  builtWithSdk: true,
  bridgeVersion: "1.0.0.0",
  wireVersion: 1,
};

const station: remoteApi.Station = {
  id: "st-1",
  label: "Bazale EPA desk",
  pair_code: "482913",
  pair_code_expires_at: "2026-11-01T10:10:00Z",
  paired: [{ name: "Innocent", paired_at: "2026-11-01T10:01:00Z" }],
};

const request: remoteApi.RemoteRequest = {
  id: "rq-1",
  full_name: "Jane Banda",
  national_id: "R5R5GC4S",
  fingers: ["RIGHT_THUMB", "LEFT_THUMB"],
  photo: "aGVsbG8=",
  requested_by: "Innocent",
  requested_at: "2026-11-01T10:02:00Z",
  expires_at: "2026-11-01T10:17:00Z",
};

const reading = (quality: number) => ({
  template: "dGVtcGxhdGU=",
  format: "ISO_19794_2",
  quality,
  deviceModel: "SDU03P",
  deviceSerial: "H39260503241",
});

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(bridge, "scannerStatus").mockResolvedValue(ready);
});

describe("Remote scanner", () => {
  it("offers to start when this computer is not a station yet", async () => {
    vi.spyOn(remoteApi, "getStation").mockResolvedValue(null);
    const open = vi.spyOn(remoteApi, "openStation").mockResolvedValue(station);
    vi.spyOn(remoteApi, "waitingRequests").mockResolvedValue([]);

    render(wrap(<RemoteScannerPage />));
    fireEvent.click(await screen.findByRole("button", { name: /^start$/i }));

    expect(await screen.findByTestId("pair-code")).toHaveTextContent("482913");
    expect(open).toHaveBeenCalled();
    expect(screen.getByText("Innocent")).toBeInTheDocument();
  });

  it("will not take a finger until the face is confirmed, and sends them all back", async () => {
    vi.spyOn(remoteApi, "getStation").mockResolvedValue(station);
    vi.spyOn(remoteApi, "waitingRequests").mockResolvedValue([request]);
    vi.spyOn(bridge, "captureFinger").mockResolvedValue(reading(72));
    const complete = vi.spyOn(remoteApi, "completeRequest").mockResolvedValue();

    render(wrap(<RemoteScannerPage />));
    await screen.findByText("Jane Banda");

    const thumb = screen.getByRole("button", { name: /right thumb/i });
    expect(thumb).toBeDisabled();

    fireEvent.click(screen.getByLabelText(/person in this photograph/i));
    await waitFor(() => expect(thumb).toBeEnabled());
    fireEvent.click(thumb);
    await screen.findByText(/right thumb · 72/i);

    const send = screen.getByRole("button", { name: /send to phone/i });
    expect(send).toBeDisabled();

    fireEvent.click(screen.getByRole("button", { name: /left thumb/i }));
    await screen.findByText(/left thumb · 72/i);
    await waitFor(() => expect(send).toBeEnabled());
    fireEvent.click(send);

    await waitFor(() => expect(complete).toHaveBeenCalledTimes(1));
    const [id, captures, face] = complete.mock.calls[0];
    expect(id).toBe("rq-1");
    expect(captures.map((c) => c.finger).sort()).toEqual(["LEFT_THUMB", "RIGHT_THUMB"]);
    expect(face).toBe(true);
  });

  it("does not keep a reading too faint to ever match", async () => {
    vi.spyOn(remoteApi, "getStation").mockResolvedValue(station);
    vi.spyOn(remoteApi, "waitingRequests").mockResolvedValue([request]);
    vi.spyOn(bridge, "captureFinger").mockResolvedValue(reading(9));

    render(wrap(<RemoteScannerPage />));
    await screen.findByText("Jane Banda");
    fireEvent.click(screen.getByLabelText(/person in this photograph/i));
    const thumb = screen.getByRole("button", { name: /right thumb/i });
    await waitFor(() => expect(thumb).toBeEnabled());
    fireEvent.click(thumb);

    expect(await screen.findByText(/too faint \(quality 9\)/i)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /right thumb/i })).toBeInTheDocument();
  });
});
