import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import OfficeSwitcher from "../../layouts/OfficeSwitcher";
import type { Office } from "../../types/auth";

function office(id: string, name: string): Office {
  return {
    id,
    code: name.toLowerCase(),
    name,
    brand: {
      programme_line: `Ministry of Agriculture · SAPP II · ${name}`,
      tagline: null,
      primary_color: "#006eb6",
      accent_color: "#f9a825",
      donor_name: name,
      has_donor_logo: false,
      donor_logo_url: null,
    },
  };
}

const ifad = office("o-ifad", "IFAD");
const ilsa = office("o-ilsa", "ILSA");

const auth = {
  user: null as null | { office: Office | null; offices: Office[] },
  chooseOffice: vi.fn(async () => undefined),
};

vi.mock("../../context/AuthContext", () => ({ useAuth: () => auth }));

function renderSwitcher() {
  return render(
    <ThemeProvider theme={theme}>
      <OfficeSwitcher />
    </ThemeProvider>,
  );
}

beforeEach(() => auth.chooseOffice.mockClear());

describe("The office switcher in the top bar", () => {
  it("names the office, and lists the others to switch to", async () => {
    auth.user = { office: ifad, offices: [ifad, ilsa] };
    renderSwitcher();

    fireEvent.click(screen.getByRole("button", { name: /Office: IFAD/ }));
    fireEvent.click(await screen.findByText("ILSA"));

    await waitFor(() => expect(auth.chooseOffice).toHaveBeenCalledWith("o-ilsa"));
  });

  it("does nothing when the current office is picked again", async () => {
    auth.user = { office: ifad, offices: [ifad, ilsa] };
    renderSwitcher();

    fireEvent.click(screen.getByRole("button", { name: /Office: IFAD/ }));
    fireEvent.click(await screen.findByRole("menuitem", { name: /IFAD/ }));

    expect(auth.chooseOffice).not.toHaveBeenCalled();
  });

  it("is a plain label for a person in one office", () => {
    auth.user = { office: ilsa, offices: [ilsa] };
    renderSwitcher();

    fireEvent.click(screen.getByRole("button", { name: "Office: ILSA" }));
    expect(screen.queryByRole("menu")).not.toBeInTheDocument();
  });
});
