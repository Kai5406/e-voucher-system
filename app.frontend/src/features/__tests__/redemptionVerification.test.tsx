import { describe, expect, it, vi, beforeEach } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import VerificationPanel, {
  type VerificationChoice,
} from "../redemptions/portal/components/VerificationPanel";
import VerificationPolicyCard from "../redemptions/components/VerificationPolicyCard";
import type { LookupVerification } from "../redemptions/portal/types";
import * as redemptionApi from "../redemptions/api";

// No fingerprint bridge on this machine unless a test says otherwise. That is
// the state every expectation below was written against, and it keeps these
// tests off the network.
vi.mock("../../lib/scannerBridge", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../../lib/scannerBridge")>()),
  scannerStatus: vi.fn().mockResolvedValue(null),
  verifyFinger: vi.fn(),
}));

const toast = { success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn(), dismiss: vi.fn() };
vi.mock("../../lib/toast", () => ({
  useToast: () => toast,
}));

// Which permissions the signed-in user holds, swapped per test.
let held: string[] = [];
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: (p: string) => held.includes(p), user: null }),
}));

function wrap(node: React.ReactNode) {
  return <ThemeProvider theme={theme}>{node}</ThemeProvider>;
}

const secondFactor: LookupVerification = {
  policy: "SECOND_FACTOR",
  policy_label: "Fingerprint or national ID card",
  policy_description: "The counter must check a fingerprint or the beneficiary's ID card.",
  accepted_methods: [
    { value: "FINGERPRINT", label: "Fingerprint matched", description: "" },
    { value: "NATIONAL_ID", label: "National ID card checked", description: "" },
  ],
  beneficiary_fingers: ["RIGHT_THUMB"],
  beneficiary_enrolled: true,
  leader_fingers: {},
};

const biometricOnly: LookupVerification = {
  ...secondFactor,
  policy: "BIOMETRIC",
  policy_label: "Fingerprint only",
  policy_description: "The counter must match a fingerprint.",
  accepted_methods: [{ value: "FINGERPRINT", label: "Fingerprint matched", description: "" }],
};

function renderPanel(
  verification: LookupVerification,
  overrides: Partial<Parameters<typeof VerificationPanel>[0]> = {},
) {
  const onChange = vi.fn();
  const value: VerificationChoice = { method: null, note: "" };
  render(
    wrap(
      <VerificationPanel
        verification={verification}
        subjectName="John Phiri"
        subjectFingers={verification.beneficiary_fingers}
        subjectId="farmer-1"
        value={value}
        onChange={onChange}
        mayOverride={false}
        {...overrides}
      />,
    ),
  );
  return { onChange };
}

beforeEach(() => {
  held = [];
  vi.clearAllMocks();
});

describe("the verification step", () => {
  it("pre-selects nothing — a default would be a check nobody performed", () => {
    renderPanel(secondFactor);

    const radios = screen.getAllByRole("radio");
    radios.forEach((radio) => expect(radio).not.toBeChecked());
    expect(screen.getByText(/Select a verification method before confirming/i)).toBeInTheDocument();
  });

  it("says the beneficiary has no fingerprint on file, while they are still standing there", () => {
    renderPanel({ ...secondFactor, beneficiary_fingers: [], beneficiary_enrolled: false }, {
      subjectFingers: [],
    });

    expect(screen.getByText(/has no fingerprint on file/i)).toBeInTheDocument();
  });

  it("lists the fingers that are on file", () => {
    renderPanel(secondFactor);

    expect(screen.getByText("Right thumb")).toBeInTheDocument();
  });

  it("does not offer an override to somebody who cannot authorise one", () => {
    renderPanel(secondFactor, { mayOverride: false });

    expect(screen.queryByText(/Hand over with no second factor/i)).not.toBeInTheDocument();
  });

  it("offers an override to somebody who holds the permission", () => {
    renderPanel(secondFactor, { mayOverride: true });

    expect(screen.getByText(/Hand over with no second factor/i)).toBeInTheDocument();
  });

  it("says why there is no fingerprint option on a PC without a scanner", async () => {
    // This used to say a browser cannot scan a finger at all. It can now, over
    // a bridge running on the same computer - so the honest message is about
    // THIS machine, not about browsers.
    renderPanel(biometricOnly, { mayOverride: false });

    await waitFor(() =>
      expect(screen.getByText(/no fingerprint scanner is set up on this computer/i)).toBeInTheDocument(),
    );
    // Better than greying out a radio button and letting the dealer guess why.
    expect(screen.getByText(/No verification method is available on this screen/i)).toBeInTheDocument();
  });

  it("reports the chosen method upwards", () => {
    const { onChange } = renderPanel(secondFactor);

    fireEvent.click(screen.getByRole("radio", { name: /national ID card/i }));

    expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ method: "NATIONAL_ID" }));
  });

  it("asks for a reason once an override is chosen", () => {
    render(
      wrap(
        <VerificationPanel
          verification={secondFactor}
          subjectName="John Phiri"
          subjectFingers={["RIGHT_THUMB"]}
          subjectId="farmer-1"
          value={{ method: "OVERRIDE", note: "" }}
          onChange={vi.fn()}
          mayOverride
        />,
      ),
    );

    expect(screen.getByLabelText(/Reason for override/i)).toBeInTheDocument();
    expect(screen.getByText(/Every override is counted and reviewed/i)).toBeInTheDocument();
  });
});

describe("the policy card", () => {
  const state: redemptionApi.VerificationPolicyState = {
    policy: "SECOND_FACTOR",
    policy_label: "Fingerprint or national ID card",
    policy_description: "A voucher number on its own is never enough.",
    accepted_methods: ["FINGERPRINT", "NATIONAL_ID"],
    options: [
      { value: "SECOND_FACTOR", label: "Fingerprint or national ID card", description: "" },
      { value: "BIOMETRIC", label: "Fingerprint only", description: "" },
    ],
    biometric_coverage: { enrolled: 40, validated: 100, percent: 40, uncovered: 60 },
    tightening_would_exclude: 60,
    pin_required: false,
  };

  it("shows what tightening would cost, before the choice is made", async () => {
    vi.spyOn(redemptionApi, "getVerificationPolicy").mockResolvedValue(state);

    render(wrap(<VerificationPolicyCard />));

    await waitFor(() =>
      expect(screen.getByText(/Fingerprints on file: 40 of 100/i)).toBeInTheDocument(),
    );
    expect(screen.getByText(/60 would need an override if tightened/i)).toBeInTheDocument();
  });

  it("hides the change button from somebody who cannot change it", async () => {
    vi.spyOn(redemptionApi, "getVerificationPolicy").mockResolvedValue(state);

    render(wrap(<VerificationPolicyCard />));

    await waitFor(() => expect(screen.getByText(/Counters must check/i)).toBeInTheDocument());
    expect(screen.queryByRole("button", { name: /^Change$/ })).not.toBeInTheDocument();
  });

  it("warns, in the dialog, how many people fingerprint-only would push onto overrides", async () => {
    held = ["redemptions.update"];
    vi.spyOn(redemptionApi, "getVerificationPolicy").mockResolvedValue(state);

    render(wrap(<VerificationPolicyCard />));

    await waitFor(() => expect(screen.getByRole("button", { name: /^Change$/ })).toBeInTheDocument());
    fireEvent.click(screen.getByRole("button", { name: /^Change$/ }));
    fireEvent.click(screen.getByRole("radio", { name: /Fingerprint only/i }));

    expect(screen.getByText(/will require a written override to collect/i)).toBeInTheDocument();
  });

  it("will not save a policy change without a reason", async () => {
    held = ["redemptions.update"];
    vi.spyOn(redemptionApi, "getVerificationPolicy").mockResolvedValue(state);
    const save = vi.spyOn(redemptionApi, "setVerificationPolicy");

    render(wrap(<VerificationPolicyCard />));

    await waitFor(() => expect(screen.getByRole("button", { name: /^Change$/ })).toBeInTheDocument());
    fireEvent.click(screen.getByRole("button", { name: /^Change$/ }));
    fireEvent.click(screen.getByRole("radio", { name: /Fingerprint only/i }));

    expect(screen.getByRole("button", { name: /Apply policy/i })).toBeDisabled();
    expect(save).not.toHaveBeenCalled();
  });

  it("saves the change with its reason", async () => {
    held = ["redemptions.update"];
    vi.spyOn(redemptionApi, "getVerificationPolicy").mockResolvedValue(state);
    const save = vi
      .spyOn(redemptionApi, "setVerificationPolicy")
      .mockResolvedValue({ ...state, policy: "BIOMETRIC", policy_label: "Fingerprint only" });

    render(wrap(<VerificationPolicyCard />));

    await waitFor(() => expect(screen.getByRole("button", { name: /^Change$/ })).toBeInTheDocument());
    fireEvent.click(screen.getByRole("button", { name: /^Change$/ }));
    fireEvent.click(screen.getByRole("radio", { name: /Fingerprint only/i }));
    fireEvent.change(screen.getByLabelText(/Reason for change/i), {
      target: { value: "Enrolment reached 96% in both districts." },
    });
    fireEvent.click(screen.getByRole("button", { name: /Apply policy/i }));

    await waitFor(() =>
      expect(save).toHaveBeenCalledWith("BIOMETRIC", "Enrolment reached 96% in both districts."),
    );
  });
});
