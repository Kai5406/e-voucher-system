import { describe, expect, it, vi, beforeEach } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import IdentityCheckPage from "../identity-check/pages/IdentityCheckPage";
import * as identityApi from "../identity-check/api";
import * as bridge from "../../lib/scannerBridge";
import { BridgeError } from "../../lib/scannerBridge";
import type { IdentityLookup } from "../identity-check/types";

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

const enrolled: IdentityLookup = {
  beneficiary: {
    id: "farmer-1",
    farmer_code: "MZS014-0001",
    full_name: "Chimwemwe Banda",
    national_id: "ABC12345",
    gender: "FEMALE",
    age: 41,
    phone: "+265 991 000 000",
    group: "Tikondane",
    group_code: "G-01",
    village: "Nkhata",
  },
  fingerprints: [
    {
      finger: "RIGHT_THUMB",
      finger_label: "Right thumb",
      template_format: "ISO_19794_2",
      template: "c3RvcmVkLXRlbXBsYXRl",
      quality: 72,
      captured_at: "2026-09-01T08:00:00+00:00",
    },
  ],
  verificationTicket: "01999999-aaaa-7bbb-8ccc-ddddddddddd0",
  verificationTicketExpiresAt: "2026-10-25T12:00:00+00:00",
  enrolledFingers: ["RIGHT_THUMB"],
};

const neverEnrolled: IdentityLookup = {
  ...enrolled,
  fingerprints: [],
  verificationTicket: null,
  verificationTicketExpiresAt: null,
  enrolledFingers: [],
};

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(bridge, "forgetBridge").mockImplementation(() => {});
  vi.spyOn(bridge, "scannerStatus").mockResolvedValue(ready);
});

async function findBeneficiary(id = "ABC12345") {
  fireEvent.change(screen.getByLabelText("National ID"), { target: { value: id } });
  fireEvent.click(screen.getByRole("button", { name: /find beneficiary/i }));
}

describe("identity check on a PC", () => {
  it("says the scanner is ready and shows its serial", async () => {
    render(wrap(<IdentityCheckPage />));

    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    // The serial is the identifier to rely on: the SDK reports DEV_UNKNOWN for
    // readers newer than its own list, so the model name proves nothing.
    expect(screen.getByText("H39260503241")).toBeTruthy();
  });

  it("will not offer a scan until a beneficiary has been found", async () => {
    render(wrap(<IdentityCheckPage />));

    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    expect(screen.queryByRole("button", { name: /scan finger/i })).toBeNull();
    expect(screen.getByText(/find a beneficiary first/i)).toBeTruthy();
  });

  it("fetches one claimed identity, not a search", async () => {
    const lookup = vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(enrolled);
    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());

    await findBeneficiary();

    await waitFor(() => expect(screen.getByText("Chimwemwe Banda")).toBeTruthy());
    expect(lookup).toHaveBeenCalledWith("ABC12345", undefined);
  });

  it("sends the stored template DOWN to the scanner and keeps the live one out of the page", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(enrolled);
    const verify = vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: true,
      id: "RIGHT_THUMB",
      score: 199,
      quality: 75,
      compared: 1,
      skipped: 0,
      deviceModel: "DEV_UNKNOWN (0)",
      deviceSerial: "H39260503241",
    });

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    await findBeneficiary();
    await waitFor(() => expect(screen.getByText("Chimwemwe Banda")).toBeTruthy());

    fireEvent.click(screen.getByRole("button", { name: /scan finger/i }));

    await waitFor(() => expect(screen.getByText(/matched — this is/i)).toBeTruthy());

    // The direction of travel is the whole design: stored templates go to the
    // bridge, and only a verdict comes back. The page is never handed a live
    // reading, so it cannot leak one.
    expect(verify).toHaveBeenCalledWith(
      [{ id: "RIGHT_THUMB", template: "c3RvcmVkLXRlbXBsYXRl" }],
      0,
    );
    expect(screen.getByText(/score 199/)).toBeTruthy();
  });

  it("reports a refusal as a refusal, and does not dress it up as a match", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(enrolled);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: false,
      id: null,
      score: 0,
      quality: 85,
      compared: 1,
      skipped: 0,
      deviceModel: "DEV_UNKNOWN (0)",
      deviceSerial: "H39260503241",
    });

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    await findBeneficiary();
    await waitFor(() => expect(screen.getByText("Chimwemwe Banda")).toBeTruthy());

    fireEvent.click(screen.getByRole("button", { name: /scan finger/i }));

    await waitFor(() => expect(screen.getByText(/did not match/i)).toBeTruthy());
    // A bad placement and the wrong person look identical, and saying so stops
    // a misplaced finger becoming an accusation.
    expect(screen.getByText(/try once more before concluding anything/i)).toBeTruthy();
    expect(screen.queryByText(/verification ticket/i)).toBeNull();
  });

  it("does not treat an unenrolled beneficiary as an impostor", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(neverEnrolled);

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    await findBeneficiary();

    await waitFor(() => expect(screen.getByText("No fingerprint on file")).toBeTruthy());
    expect(screen.getByText(/this is not evidence against them/i)).toBeTruthy();
    // Nothing to compare against means no scan to offer, rather than a scan
    // that is certain to fail.
    expect(screen.queryByRole("button", { name: /scan finger/i })).toBeNull();
  });

  it("shows the ticket only after a real match", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(enrolled);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: true,
      id: "RIGHT_THUMB",
      score: 180,
      quality: 70,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    await findBeneficiary();
    await waitFor(() => expect(screen.getByText("Chimwemwe Banda")).toBeTruthy());

    expect(screen.queryByText(enrolled.verificationTicket!)).toBeNull();

    fireEvent.click(screen.getByRole("button", { name: /scan finger/i }));

    await waitFor(() => expect(screen.getByText(enrolled.verificationTicket!)).toBeTruthy());
  });

  it("names the scanner problem rather than saying the check failed", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(enrolled);
    vi.spyOn(bridge, "verifyFinger").mockRejectedValue(
      new BridgeError("CAPTURE_TIMEOUT", bridge.bridgeErrorMessage("CAPTURE_TIMEOUT")),
    );

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    await findBeneficiary();
    await waitFor(() => expect(screen.getByText("Chimwemwe Banda")).toBeTruthy());

    fireEvent.click(screen.getByRole("button", { name: /scan finger/i }));

    // "Could not verify" would send three different people to look in three
    // wrong places. Each failure keeps its own sentence.
    await waitFor(() => expect(screen.getByText(/place the finger flat on the pad/i)).toBeTruthy());
  });

  it("tells the operator what to do when no bridge is installed", async () => {
    vi.spyOn(bridge, "scannerStatus").mockResolvedValue(null);

    render(wrap(<IdentityCheckPage />));

    await waitFor(() =>
      expect(screen.getByText(/no fingerprint scanner software is running/i)).toBeTruthy(),
    );
  });

  it("notices the scanner arriving without anybody pressing a button", async () => {
    // The real sequence: the page loads while the browser is still busy, the
    // first probe comes back with nothing, and then the bridge is there. An
    // operator should not have to work out that a button will fix it.
    const status = vi
      .spyOn(bridge, "scannerStatus")
      .mockResolvedValueOnce(null)
      .mockResolvedValue(ready);

    render(wrap(<IdentityCheckPage />));
    await waitFor(() =>
      expect(screen.getByText(/no fingerprint scanner software is running/i)).toBeTruthy(),
    );

    // Coming back to the tab is the moment that usually follows "let me plug
    // it in", so it re-checks there rather than waiting for the next tick.
    fireEvent.focus(window);

    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    expect(status.mock.calls.length).toBeGreaterThan(1);
  });

  it("explains a refused origin, because only re-running the installer fixes it", async () => {
    vi.spyOn(bridge, "scannerStatus").mockRejectedValue(
      new BridgeError("FORBIDDEN_ORIGIN", bridge.bridgeErrorMessage("FORBIDDEN_ORIGIN")),
    );

    render(wrap(<IdentityCheckPage />));

    await waitFor(() => expect(screen.getByText(/re-run its installer/i)).toBeTruthy());
  });

  it("passes the chosen finger through as its ANSI code", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockResolvedValue(enrolled);
    const verify = vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: true,
      id: "LEFT_INDEX",
      score: 150,
      quality: 60,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());

    fireEvent.change(screen.getByLabelText("National ID"), { target: { value: "ABC12345" } });
    fireEvent.mouseDown(screen.getByRole("combobox"));
    fireEvent.click(screen.getByRole("option", { name: "left index" }));
    fireEvent.click(screen.getByRole("button", { name: /find beneficiary/i }));
    await waitFor(() => expect(screen.getByText("Chimwemwe Banda")).toBeTruthy());

    fireEvent.click(screen.getByRole("button", { name: /scan finger/i }));

    // 7, from the server's own FingerPosition enum. A mismatch here would ask
    // the scanner to check the wrong finger.
    await waitFor(() => expect(verify).toHaveBeenCalledWith(expect.anything(), 7));
  });

  it("shows the server's own sentence when the ID is unknown", async () => {
    vi.spyOn(identityApi, "lookupByNationalId").mockRejectedValue({
      response: { status: 404, data: { message: "No beneficiary was found for that National ID." } },
    });

    render(wrap(<IdentityCheckPage />));
    await waitFor(() => expect(screen.getByText("Ready")).toBeTruthy());
    await findBeneficiary("NOPE999");

    await waitFor(() =>
      expect(screen.getByText("No beneficiary was found for that National ID.")).toBeTruthy(),
    );
  });
});
