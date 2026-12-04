import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { theme } from "../../theme";
import { ToastProvider } from "../../lib/toast";
import UserViewPage from "../users/pages/UserViewPage";
import { getUser, releaseUserDevice } from "../users/api";
import type { UserRecord } from "../users/types";

vi.mock("../users/api", () => ({ getUser: vi.fn(), releaseUserDevice: vi.fn() }));

let grants: string[] = [];
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: (permission: string) => grants.includes(permission) }),
}));

const getUserMock = vi.mocked(getUser);
const releaseMock = vi.mocked(releaseUserDevice);

function dealer(bound: boolean): UserRecord {
  return {
    id: "u-1",
    name: "Temwanani Banda",
    email: "t@example.test",
    user_type: "DEALER",
    role: "dealer",
    roles: ["dealer"],
    device_bound: bound,
    device_bound_at: bound ? "2026-12-02T07:31:29Z" : null,
  };
}

function renderPage() {
  render(
    <ThemeProvider theme={theme}>
      <ToastProvider>
        <MemoryRouter initialEntries={["/users/u-1"]}>
          <Routes>
            <Route path="/users/:id" element={<UserViewPage />} />
          </Routes>
        </MemoryRouter>
      </ToastProvider>
    </ThemeProvider>,
  );
}

beforeEach(() => {
  getUserMock.mockReset();
  releaseMock.mockReset();
  grants = ["users.release_device"];
});

describe("Release a bound phone from the user page", () => {
  it("releases the phone after a confirm", async () => {
    getUserMock.mockResolvedValue(dealer(true));
    releaseMock.mockResolvedValue();
    renderPage();

    fireEvent.click(await screen.findByRole("button", { name: /release phone/i }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(within(dialog).getByRole("button", { name: /release phone/i }));

    await waitFor(() => expect(releaseMock).toHaveBeenCalledWith("u-1"));
    expect(await screen.findByText("No phone bound")).toBeInTheDocument();
  });

  it("has no button when no phone is bound", async () => {
    getUserMock.mockResolvedValue(dealer(false));
    renderPage();

    expect(await screen.findByText("No phone bound")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /release phone/i })).not.toBeInTheDocument();
  });

  it("has no button without the grant", async () => {
    grants = [];
    getUserMock.mockResolvedValue(dealer(true));
    renderPage();

    expect(await screen.findByText(/^Bound/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /release phone/i })).not.toBeInTheDocument();
  });
});
