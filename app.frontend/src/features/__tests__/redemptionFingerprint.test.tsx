import { describe, expect, it, vi, beforeEach } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import VerificationPanel, {
  type VerificationChoice,
} from "../redemptions/portal/components/VerificationPanel";
import type { LookupVerification } from "../redemptions/portal/types";
import * as identityApi from "../identity-check/api";
import * as bridge from "../../lib/scannerBridge";
import { BridgeError } from "../../lib/scannerBridge";
import type { IdentityLookup } from "../identity-check/types";

const toast = { success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn(), dismiss: vi.fn() };
vi.mock("../../lib/toast", () => ({ useToast: () => toast }));
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: () => false, user: null }),
}));

function wrap(node: React.ReactNode) {
  return <ThemeProvider theme={theme}>{node}</ThemeProvider>;
}

const secondFactor: LookupVerification = {
  policy: "SECOND_FACTOR",
  policy_label: "Fingerprint or national ID card",
  policy_description: "",
  accepted_methods: [
    { value: "FINGERPRINT", label: "Fingerprint matched", description: "" },
    { value: "NATIONAL_ID", label: "National ID card checked", description: "" },
  ],
  beneficiary_fingers: ["RIGHT_THUMB"],
  beneficiary_enrolled: true,
  leader_fingers: {},
};

const ready: bridge.BridgeStatus = {
  reader: "READY",
  detail: null,
  deviceModel: "DEV_UNKNOWN (0)",
  deviceSerial: "H39260503241",
  builtWithSdk: true,
  bridgeVersion: "1.1.2",
  wireVersion: 1,
};

const served: IdentityLookup = {
  beneficiary: {
    id: "farmer-1",
    farmer_code: "MZS014-0001",
    full_name: "John Phiri",
    national_id: "ABC12345",
    gender: "M",
    age: 44,
    phone: null,
    group: null,
    group_code: null,
    village: null,
  },
  fingerprints: [
    {
      finger: "RIGHT_THUMB",
      finger_label: "Right thumb",
      template_format: "ISO_19794_2",
      template: "c3RvcmVkLXRlbXBsYXRl",
      quality: 70,
      captured_at: null,
    },
  ],
  verificationTicket: "01999999-aaaa-7bbb-8ccc-ddddddddddd0",
  verificationTicketExpiresAt: null,
  enrolledFingers: ["RIGHT_THUMB"],
};

function renderPanel(value: VerificationChoice = { method: null, note: "" }) {
  const onChange = vi.fn();
  render(
    wrap(
      <VerificationPanel
        verification={secondFactor}
        subjectName="John Phiri"
        subjectFingers={["RIGHT_THUMB"]}
        subjectId="farmer-1"
        value={value}
        onChange={onChange}
        mayOverride={false}
      />,
    ),
  );
  return { onChange };
}

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(bridge, "scannerStatus").mockResolvedValue(ready);
});

describe("verifying a collector by fingerprint at the counter", () => {
  it("offers the fingerprint option once a scanner is on this computer", async () => {
    renderPanel();

    await waitFor(() =>
      expect(screen.getByRole("button", { name: /scan john phiri's finger/i })).toBeTruthy(),
    );
  });

  it("asks the server for the collector by id, not by a typed national ID", async () => {
    // The voucher already named its beneficiary. Making the dealer type a
    // national ID would add a step without adding proof, and shipping national
    // IDs in the lookup so the browser could quote them back would spread them
    // across every lookup for nothing.
    const lookup = vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: true,
      id: "RIGHT_THUMB",
      score: 180,
      quality: 71,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    renderPanel();
    await waitFor(() => screen.getByRole("button", { name: /scan john phiri/i }));
    fireEvent.click(screen.getByRole("button", { name: /scan john phiri/i }));

    await waitFor(() => expect(lookup).toHaveBeenCalledWith({ farmerId: "farmer-1" }));
  });

  it("claims a match only with the ticket that came with it", async () => {
    // Without the ticket, FINGERPRINT is a checkbox anybody could tick from a
    // desk. The server refuses a claim that cannot quote one, and this is
    // where the quote is picked up.
    vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: true,
      id: "RIGHT_THUMB",
      score: 180,
      quality: 71,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    const { onChange } = renderPanel();
    await waitFor(() => screen.getByRole("button", { name: /scan john phiri/i }));
    fireEvent.click(screen.getByRole("button", { name: /scan john phiri/i }));

    await waitFor(() =>
      expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
          method: "FINGERPRINT",
          ticketId: served.verificationTicket,
          score: 180,
          finger: "RIGHT_THUMB",
        }),
      ),
    );
  });

  it("sends the stored template down and never holds the live one", async () => {
    vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    const verify = vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: true,
      id: "RIGHT_THUMB",
      score: 180,
      quality: 71,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    renderPanel();
    await waitFor(() => screen.getByRole("button", { name: /scan john phiri/i }));
    fireEvent.click(screen.getByRole("button", { name: /scan john phiri/i }));

    await waitFor(() =>
      expect(verify).toHaveBeenCalledWith(
        [{ id: "RIGHT_THUMB", template: "c3RvcmVkLXRlbXBsYXRl" }],
        0,
      ),
    );
  });

  it("claims nothing when the finger does not match", async () => {
    vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: false,
      id: null,
      score: 0,
      quality: 80,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    const { onChange } = renderPanel();
    await waitFor(() => screen.getByRole("button", { name: /scan john phiri/i }));
    fireEvent.click(screen.getByRole("button", { name: /scan john phiri/i }));

    await waitFor(() => expect(screen.getByText(/that finger did not match/i)).toBeTruthy());

    // Cleared, never set. A failed check must not leave a method selected
    // behind it.
    expect(onChange).toHaveBeenCalledWith({ method: null, note: "" });
    expect(onChange).not.toHaveBeenCalledWith(
      expect.objectContaining({ method: "FINGERPRINT" }),
    );
    // And it says why a near-miss is not an accusation.
    expect(screen.getByText(/looks exactly like the wrong person/i)).toBeTruthy();
  });

  it("drops a previous match the moment a new scan starts", async () => {
    // Trying again with a spent ticket still selected is how a failed check
    // ends up being confirmed.
    vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockResolvedValue({
      matched: false,
      id: null,
      score: 0,
      quality: 80,
      compared: 1,
      skipped: 0,
      deviceModel: null,
      deviceSerial: null,
    });

    const { onChange } = renderPanel({
      method: "FINGERPRINT",
      note: "",
      ticketId: "an-older-ticket",
      score: 190,
    });

    await waitFor(() => screen.getByRole("button", { name: /scan again/i }));
    fireEvent.click(screen.getByRole("button", { name: /scan again/i }));

    await waitFor(() => expect(onChange).toHaveBeenCalledWith({ method: null, note: "" }));
  });

  it("will not let anybody tick the fingerprint box by hand", async () => {
    // It is a statement about what the scanner found, not a choice.
    renderPanel();

    await waitFor(() => screen.getByRole("button", { name: /scan john phiri/i }));

    const radio = screen.getByRole("radio", { name: /fingerprint matched/i });
    expect(radio).toBeDisabled();
  });

  it("names the scanner's own problem rather than saying the check failed", async () => {
    vi.spyOn(identityApi, "lookupIdentity").mockResolvedValue(served);
    vi.spyOn(bridge, "verifyFinger").mockRejectedValue(
      new BridgeError("CAPTURE_TIMEOUT", bridge.bridgeErrorMessage("CAPTURE_TIMEOUT")),
    );

    renderPanel();
    await waitFor(() => screen.getByRole("button", { name: /scan john phiri/i }));
    fireEvent.click(screen.getByRole("button", { name: /scan john phiri/i }));

    await waitFor(() =>
      expect(screen.getByText(/place the finger flat on the pad/i)).toBeTruthy(),
    );
  });

  it("does not offer a scan for somebody who was never enrolled", async () => {
    render(
      wrap(
        <VerificationPanel
          verification={secondFactor}
          subjectName="John Phiri"
          subjectFingers={[]}
          subjectId="farmer-1"
          value={{ method: null, note: "" }}
          onChange={vi.fn()}
          mayOverride={false}
        />,
      ),
    );

    await waitFor(() => expect(screen.getByText(/has no fingerprint on file/i)).toBeTruthy());
    expect(screen.queryByRole("button", { name: /scan/i })).toBeNull();
  });

  it("does not offer a scan before a group leader has been named", async () => {
    // subjectId is null while "a leader collects" is chosen but nobody is
    // picked. Scanning then would fetch the wrong person's template.
    render(
      wrap(
        <VerificationPanel
          verification={secondFactor}
          subjectName="The group leader"
          subjectFingers={["RIGHT_THUMB"]}
          subjectId={null}
          value={{ method: null, note: "" }}
          onChange={vi.fn()}
          mayOverride={false}
        />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByText(/how did you check this is the right person/i)).toBeTruthy(),
    );
    expect(screen.queryByRole("button", { name: /scan/i })).toBeNull();
  });
});
