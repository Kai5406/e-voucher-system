import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { theme } from "../../theme";
import ChooseOffice from "../../pages/ChooseOffice";
import ProtectedRoute from "../../routes/ProtectedRoute";
import type { Office, Session } from "../../types/auth";

function brand(line: string): Office["brand"] {
  return {
    programme_line: line,
    tagline: null,
    primary_color: "#006eb6",
    accent_color: "#f9a825",
    donor_name: line,
    has_donor_logo: false,
    donor_logo_url: null,
  };
}

const ifad: Office = { id: "o-ifad", code: "ifad", name: "IFAD", brand: brand("SAPP II · IFAD") };
const ilsa: Office = { id: "o-ilsa", code: "ilsa", name: "ILSA", brand: brand("EU-funded") };

const auth = {
  user: null as Session | null,
  can: () => true,
  chooseOffice: vi.fn(async () => undefined),
  logout: vi.fn(async () => undefined),
};

vi.mock("../../context/AuthContext", () => ({ useAuth: () => auth }));

function session(fields: Partial<Session>): Session {
  return {
    id: "u-1",
    name: "Tadala Phiri",
    email: "tadala@example.test",
    user_type: "INTERNAL",
    roles: [],
    role: null,
    permissions: [],
    token: "t",
    ...fields,
  };
}

function renderAt(path: string) {
  return render(
    <ThemeProvider theme={theme}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/choose-office" element={<ChooseOffice />} />
          <Route path="/login" element={<p>login page</p>} />
          <Route
            path="/dashboard"
            element={
              <ProtectedRoute>
                <p>dashboard page</p>
              </ProtectedRoute>
            }
          />
        </Routes>
      </MemoryRouter>
    </ThemeProvider>,
  );
}

beforeEach(() => {
  auth.chooseOffice.mockClear();
});

describe("Choosing an office", () => {
  it("sends a person with no office chosen to the picker before any page", () => {
    auth.user = session({ office: null, offices: [ifad, ilsa] });
    renderAt("/dashboard");

    expect(screen.getByText("Choose an office")).toBeInTheDocument();
    expect(screen.queryByText("dashboard page")).not.toBeInTheDocument();
  });

  it("lets a session from before offices through, as its only office", () => {
    auth.user = session({});
    renderAt("/dashboard");

    expect(screen.getByText("dashboard page")).toBeInTheDocument();
  });

  it("opens the office that is picked", async () => {
    auth.user = session({ office: null, offices: [ifad, ilsa] });
    renderAt("/choose-office");

    expect(screen.getByText("EU-funded")).toBeInTheDocument();
    fireEvent.click(screen.getByText("ILSA"));

    await waitFor(() => expect(auth.chooseOffice).toHaveBeenCalledWith("o-ilsa"));
  });

  it("says so when the account is in no office", () => {
    auth.user = session({ office: null, offices: [] });
    renderAt("/choose-office");

    expect(screen.getByText(/not in any office/)).toBeInTheDocument();
  });
});
