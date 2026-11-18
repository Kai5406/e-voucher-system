import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme, brandedTheme } from "../../theme";
import OfficeBrandingPage from "../office-branding/pages/OfficeBrandingPage";
import * as brandApi from "../office-branding/api";
import type { Office } from "../../types/auth";

const updateSessionUser = vi.fn();

vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ user: { office: { name: "ILSA" } }, updateSessionUser }),
}));

vi.mock("../../lib/toast", () => ({
  useToast: () => ({ success: vi.fn(), error: vi.fn() }),
}));

const ilsa: Office = {
  id: "o-ilsa",
  code: "ilsa",
  name: "ILSA",
  brand: {
    programme_line: "Ministry of Agriculture · SAPP II · ILSA",
    tagline: null,
    primary_color: "#006eb6",
    accent_color: "#f9a825",
    donor_name: "ILSA",
    has_donor_logo: false,
    donor_logo_url: null,
  },
};

function renderPage() {
  return render(
    <ThemeProvider theme={theme}>
      <OfficeBrandingPage />
    </ThemeProvider>,
  );
}

beforeEach(() => {
  vi.restoreAllMocks();
  updateSessionUser.mockClear();
});

describe("Office branding", () => {
  it("saves the donor's name and colours, and repaints the app at once", async () => {
    vi.spyOn(brandApi, "getOfficeBrand").mockResolvedValue(ilsa);
    const saved: Office = { ...ilsa, brand: { ...ilsa.brand, donor_name: "European Union", primary_color: "#003399" } };
    const update = vi.spyOn(brandApi, "updateOfficeBrand").mockResolvedValue(saved);
    renderPage();

    const donor = await screen.findByLabelText("Donor name");
    fireEvent.change(donor, { target: { value: "European Union" } });
    fireEvent.change(screen.getByLabelText("Main colour"), { target: { value: "#003399" } });
    fireEvent.click(screen.getByText("Save branding"));

    await waitFor(() =>
      expect(update).toHaveBeenCalledWith(expect.objectContaining({ donor_name: "European Union", primary_color: "#003399" })),
    );
    await waitFor(() => expect(updateSessionUser).toHaveBeenLastCalledWith({ office: saved }));
    expect(screen.getByText("European Union e-Voucher Programme")).toBeInTheDocument();
  });

  it("uploads a donor logo", async () => {
    vi.spyOn(brandApi, "getOfficeBrand").mockResolvedValue(ilsa);
    const upload = vi
      .spyOn(brandApi, "uploadDonorLogo")
      .mockResolvedValue({ ...ilsa, brand: { ...ilsa.brand, has_donor_logo: true, donor_logo_url: "https://x/logo.png" } });
    renderPage();
    await screen.findByLabelText("Donor name");

    const file = new File(["png"], "eu-flag.png", { type: "image/png" });
    fireEvent.change(screen.getByTestId("donor-logo-input"), { target: { files: [file] } });

    await waitFor(() => expect(upload).toHaveBeenCalledWith(file));
    expect(await screen.findByText("Replace")).toBeInTheDocument();
  });
});

describe("Office colours", () => {
  it("keeps the base theme for today's colours, and repaints for an office's own", () => {
    expect(brandedTheme({ primary_color: "#006eb6", accent_color: "#f9a825" })).toBe(theme);
    expect(brandedTheme({ primary_color: "#003399", accent_color: "#FFCC00" }).palette.primary.main).toBe("#003399");
  });
});
