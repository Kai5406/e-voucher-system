import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import PinDisplaySwitch from "../notifications/components/PinDisplaySwitch";
import * as smsApi from "../notifications/api";

const auth = { can: vi.fn() };
vi.mock("../../context/AuthContext", () => ({ useAuth: () => auth }));
vi.mock("../../lib/toast", () => ({
  useToast: () => ({ success: vi.fn(), error: vi.fn() }),
}));

describe("Show PINs on the SMS log", () => {
  beforeEach(() => {
    vi.restoreAllMocks();
    auth.can.mockReset();
  });

  it("is hidden from people without notifications.show_pins", () => {
    auth.can.mockReturnValue(false);
    const get = vi.spyOn(smsApi, "getPinDisplay");
    const { container } = render(<PinDisplaySwitch />);
    expect(container).toBeEmptyDOMElement();
    expect(get).not.toHaveBeenCalled();
  });

  it("turns the switch on for a holder", async () => {
    auth.can.mockImplementation((p: string) => p === "notifications.show_pins");
    vi.spyOn(smsApi, "getPinDisplay").mockResolvedValue({ show_pins: false, gateway: "log", applies: true });
    const set = vi
      .spyOn(smsApi, "setPinDisplay")
      .mockResolvedValue({ show_pins: true, gateway: "log", applies: true });

    render(<PinDisplaySwitch />);
    fireEvent.click(await screen.findByRole("checkbox", { name: /show pins/i }));

    await waitFor(() => expect(set).toHaveBeenCalledWith(true));
  });

  it("says it has no effect with a real gateway", async () => {
    auth.can.mockReturnValue(true);
    vi.spyOn(smsApi, "getPinDisplay").mockResolvedValue({ show_pins: true, gateway: "africastalking", applies: false });

    render(<PinDisplaySwitch />);
    expect(await screen.findByText(/has no effect/i)).toBeInTheDocument();
  });
});
