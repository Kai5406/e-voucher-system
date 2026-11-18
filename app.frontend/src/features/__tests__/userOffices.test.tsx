import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import UserForm from "../users/components/UserForm";
import * as usersApi from "../users/api";
import type { Office } from "../../types/auth";

vi.mock("../districts/useDistricts", () => ({ useDistricts: () => ({ districts: [] }) }));

function office(id: string, name: string): Office {
  return {
    id,
    code: name.toLowerCase(),
    name,
    brand: {
      programme_line: `SAPP II · ${name}`,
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

function renderForm(offices: string[], onSubmit = vi.fn(async () => undefined)) {
  render(
    <ThemeProvider theme={theme}>
      <MemoryRouter>
        <UserForm
          mode="edit"
          defaultValues={{ name: "Tadala Phiri", email: "tadala@example.test", roles: ["officer"], offices }}
          submitLabel="Save changes"
          onSubmit={onSubmit}
        />
      </MemoryRouter>
    </ThemeProvider>,
  );
  return onSubmit;
}

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(usersApi, "listRoles").mockResolvedValue(["officer", "admin"]);
});

describe("Offices on the user form", () => {
  it("shows the offices the editor manages, with this person's ticked", async () => {
    vi.spyOn(usersApi, "listOfficeOptions").mockResolvedValue([ifad, ilsa]);
    renderForm(["o-ifad"]);

    const field = await screen.findByLabelText("Offices");
    const box = field.closest(".MuiAutocomplete-root") as HTMLElement;
    expect(within(box).getByText("IFAD")).toBeInTheDocument();
    expect(within(box).queryByText("ILSA")).not.toBeInTheDocument();
  });

  it("hides the field when there is only one office to give", async () => {
    vi.spyOn(usersApi, "listOfficeOptions").mockResolvedValue([ilsa]);
    renderForm(["o-ilsa"]);

    await screen.findByText("Roles");
    expect(screen.queryByLabelText("Offices")).not.toBeInTheDocument();
  });

  it("sends only the offices the editor manages, never the others", async () => {
    vi.spyOn(usersApi, "listOfficeOptions").mockResolvedValue([ilsa]);
    const onSubmit = renderForm(["o-ifad", "o-ilsa"]);

    await screen.findByText("Roles");
    fireEvent.change(screen.getByPlaceholderText("e.g. Mary Banda"), { target: { value: "Tadala P." } });
    fireEvent.click(screen.getByText("Save changes"));

    await waitFor(() => expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ offices: [] })));
  });

  it("refuses to save with no office ticked", async () => {
    vi.spyOn(usersApi, "listOfficeOptions").mockResolvedValue([ifad, ilsa]);
    const onSubmit = renderForm([]);

    await screen.findByLabelText("Offices");
    fireEvent.change(screen.getByPlaceholderText("e.g. Mary Banda"), { target: { value: "Tadala P." } });
    fireEvent.click(screen.getByText("Save changes"));

    expect(await screen.findByText("Choose at least one office")).toBeInTheDocument();
    expect(onSubmit).not.toHaveBeenCalled();
  });
});
