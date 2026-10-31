import { describe, expect, it, vi, beforeEach } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import TwoFactorCard from "../TwoFactorCard";
import { ToastProvider } from "../../../../lib/toast";
import { theme } from "../../../../theme";
import type { TwoFactorStatus } from "../../../../types/auth";

/**
 * The card's job is to be honest about what this server can deliver.
 *
 * A settings page that lists "email" on a deployment whose mail driver writes
 * to a log file is how a programme ends up believing it has two-factor
 * authentication when what it has is a log file. These tests hold that line.
 */
vi.mock("../../../../lib/api", () => ({
  fetchTwoFactorStatus: vi.fn(),
  startAuthenticatorEnrolment: vi.fn(),
  confirmAuthenticatorEnrolment: vi.fn(),
  disableAuthenticator: vi.fn(),
  regenerateRecoveryCodes: vi.fn(),
}));

// jsdom has no canvas, and the typed key below the QR is a complete
// alternative anyway — which is the point being relied on here.
vi.mock("qrcode", () => ({
  default: { toDataURL: vi.fn().mockRejectedValue(new Error("no canvas")) },
}));

import { fetchTwoFactorStatus } from "../../../../lib/api";

function status(overrides: Partial<TwoFactorStatus> = {}): TwoFactorStatus {
  return {
    authenticator: { enabled: false, confirmed_at: null, recovery_codes_remaining: 0 },
    email: { configured: false, usable: false },
    sms: { configured: false, usable: false },
    available: [],
    ...overrides,
  };
}

function renderCard() {
  return render(
    <ThemeProvider theme={theme}>
      <ToastProvider>
        <TwoFactorCard />
      </ToastProvider>
    </ThemeProvider>,
  );
}

describe("TwoFactorCard", () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it("says plainly when the server can send neither email nor SMS", async () => {
    vi.mocked(fetchTwoFactorStatus).mockResolvedValue(status());

    renderCard();

    await waitFor(() =>
      expect(screen.getByText(/written to the server log only/i)).toBeInTheDocument(),
    );
    expect(screen.getByText(/Email · not configured on this server/i)).toBeInTheDocument();
    expect(screen.getByText(/SMS · not configured on this server/i)).toBeInTheDocument();
  });

  it("does not warn once a mail transport is configured", async () => {
    vi.mocked(fetchTwoFactorStatus).mockResolvedValue(
      status({ email: { configured: true, usable: true }, available: ["EMAIL"] }),
    );

    renderCard();

    await waitFor(() =>
      expect(screen.getByText(/Email · available/i)).toBeInTheDocument(),
    );
    expect(screen.queryByText(/written to the server log only/i)).not.toBeInTheDocument();
  });

  it("offers setup when the authenticator is off", async () => {
    vi.mocked(fetchTwoFactorStatus).mockResolvedValue(status());

    renderCard();

    await waitFor(() =>
      expect(
        screen.getByRole("button", { name: /set up an authenticator app/i }),
      ).toBeInTheDocument(),
    );
  });

  it("warns when the recovery codes are nearly gone", async () => {
    vi.mocked(fetchTwoFactorStatus).mockResolvedValue(
      status({
        authenticator: {
          enabled: true,
          confirmed_at: "2026-10-26T08:00:00Z",
          recovery_codes_remaining: 1,
        },
      }),
    );

    renderCard();

    // Running out silently means losing the phone becomes an administrator's
    // problem, and the administrator may be the person locked out.
    await waitFor(() =>
      expect(screen.getByText(/few recovery codes remain/i)).toBeInTheDocument(),
    );
  });
});
