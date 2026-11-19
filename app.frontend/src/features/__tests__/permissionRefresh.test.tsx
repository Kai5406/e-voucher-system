import { beforeEach, describe, expect, it, vi } from "vitest";
import { act, render, screen, waitFor } from "@testing-library/react";
import * as api from "../../lib/api";
import { AuthProvider, useAuth } from "../../context/AuthContext";
import type { AuthUser, Session } from "../../types/auth";

function Probe() {
  const { can } = useAuth();
  return <span>{can("farmers.allow_recapture") ? "allowed" : "hidden"}</span>;
}

const stale = {
  id: "u1",
  name: "Admin",
  email: "admin@example.test",
  role: "admin",
  roles: ["admin"],
  permissions: ["farmers.view"],
  token: "t-1",
} as unknown as Session;

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(api, "getStoredSession").mockReturnValue(stale);
  vi.spyOn(api, "storeSession").mockImplementation(() => undefined);
});

describe("Permissions after a deploy", () => {
  it("are read again when the app opens, with no sign-out", async () => {
    vi.spyOn(api, "fetchMe").mockResolvedValue({
      ...stale,
      permissions: ["farmers.view", "farmers.allow_recapture"],
    } as unknown as AuthUser);

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>,
    );

    expect(await screen.findByText("allowed")).toBeInTheDocument();
    // The token is kept: the person stays signed in.
    expect(api.storeSession).toHaveBeenLastCalledWith(expect.objectContaining({ token: "t-1" }));
  });

  it("are read again when the tab comes back into view", async () => {
    const me = vi
      .spyOn(api, "fetchMe")
      .mockResolvedValueOnce(stale as unknown as AuthUser)
      .mockResolvedValue({ ...stale, permissions: ["farmers.allow_recapture"] } as unknown as AuthUser);

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>,
    );
    await waitFor(() => expect(me).toHaveBeenCalledTimes(1));
    expect(screen.getByText("hidden")).toBeInTheDocument();

    act(() => {
      document.dispatchEvent(new Event("visibilitychange"));
    });

    expect(await screen.findByText("allowed")).toBeInTheDocument();
  });

  it("keeps the stored session when the server cannot be reached", async () => {
    vi.spyOn(api, "fetchMe").mockRejectedValue(new Error("offline"));

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>,
    );

    await waitFor(() => expect(api.fetchMe).toHaveBeenCalled());
    expect(screen.getByText("hidden")).toBeInTheDocument();
  });
});
