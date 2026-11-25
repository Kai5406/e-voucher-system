import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import CounterDeskPage from "../remote-verify/pages/CounterDeskPage";
import * as deskApi from "../remote-verify/api";
import * as identityApi from "../identity-check/api";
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

const station: deskApi.Station = {
  id: "st-1",
  label: "Bazale shop PC",
  pair_code: "482913",
  pair_code_expires_at: "2026-11-25T10:10:00Z",
  paired: [{ name: "Dealer phone", paired_at: "2026-11-25T10:01:00Z" }],
};

const check: deskApi.CounterCheck = {
  id: "rq-1",
  farmer_id: "farmer-1",
  full_name: "Lemson Ziwa",
  national_id_tail: "19AW",
  voucher_code: "BLK019-0045/1",
  requested_by: "Dealer phone",
  requested_at: "2026-11-25T10:02:00Z",
  expires_at: "2026-11-25T10:17:00Z",
};

const served = {
  beneficiary: {},
  fingerprints: [{ finger: "RIGHT_THUMB", template: "dGVtcGxhdGU=" }],
  verificationTicket: "ticket-1",
  verificationTicketExpiresAt: "2026-11-25T10:20:00Z",
} as unknown as Awaited<ReturnType<typeof identityApi.lookupIdentity>>;

const match = (matched: boolean, score: number): bridge.MatchResult => ({
  matched,
  id: matched ? "RIGHT_THUMB" : null,
  score,
  quality: 80,
  compared: 1,
  skipped: 0,
  deviceModel: "SDU03P",
  deviceSerial: "H39260503241",
});

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(bridge, "scannerStatus").mockResolvedValue(ready);
});

describe("Counter fingerprint desk", () => {
  it("offers to start when this computer is not a station yet", async () => {
    vi.spyOn(deskApi, "getCounterStation").mockResolvedValue(null);
    const open = vi.spyOn(deskApi, "openCounterStation").mockResolvedValue(station);
    vi.spyOn(deskApi, "waitingChecks").mockResolvedValue([]);

    render(wrap(<CounterDeskPage />));
    fireEvent.click(await screen.findByRole("button", { name: /^start$/i }));

    expect(await screen.findByTestId("pair-code")).toHaveTextContent("482913");
    expect(open).toHaveBeenCalled();
  });

  it("reads the finger, matches it against the person, and sends the ticket back", async () => {
    vi.spyOn(deskApi, "getCounterStation").mockResolvedValue(station);
    vi.spyOn(deskApi, "waitingChecks").mockResolvedValue([check]);
    const lookup = vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue(match(true, 160));
    const complete = vi.spyOn(deskApi, "completeCheck").mockResolvedValue();

    render(wrap(<CounterDeskPage />));
    expect(await screen.findByText("Lemson Ziwa")).toBeInTheDocument();
    expect(screen.getByText(/ending 19AW/)).toBeInTheDocument();

    const read = screen.getByRole("button", { name: /read finger/i });
    await waitFor(() => expect(read).toBeEnabled());
    fireEvent.click(read);

    await waitFor(() => expect(complete).toHaveBeenCalledTimes(1));
    expect(lookup).toHaveBeenCalledWith({ farmerId: "farmer-1" });
    expect(complete).toHaveBeenCalledWith("rq-1", { ticketId: "ticket-1", score: 160, finger: "RIGHT_THUMB" });
  });

  it("sends nothing back when the finger does not match", async () => {
    vi.spyOn(deskApi, "getCounterStation").mockResolvedValue(station);
    vi.spyOn(deskApi, "waitingChecks").mockResolvedValue([check]);
    vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue(match(false, 12));
    const complete = vi.spyOn(deskApi, "completeCheck").mockResolvedValue();

    render(wrap(<CounterDeskPage />));
    const read = await screen.findByRole("button", { name: /read finger/i });
    await waitFor(() => expect(read).toBeEnabled());
    fireEvent.click(read);

    expect(await screen.findByText(/no match \(score 12\)/i)).toBeInTheDocument();
    expect(complete).not.toHaveBeenCalled();
  });
});
