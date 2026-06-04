import { api } from "../../lib/api";
import type { Session } from "../../types/auth";

export async function updateProfile(payload: { name: string; email: string }): Promise<Session> {
  const { data } = await api.patch<{ data: Omit<Session, "token"> }>("/v1/auth/profile", payload);
  return data.data as Session;
}

export async function changePassword(payload: {
  current_password: string;
  password: string;
  password_confirmation: string;
}): Promise<void> {
  await api.post("/v1/auth/change-password", payload);
}
