import axios from "axios";
import type { AuthUser, LoginCredentials, Session } from "../types/auth";

const STORAGE_KEY = "evoucher_auth";

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? "https://e-voucher-backend.test/api",
  headers: { Accept: "application/json" },
});

export function getStoredSession(): Session | null {
  const raw = localStorage.getItem(STORAGE_KEY);
  if (!raw) return null;
  try {
    return JSON.parse(raw) as Session;
  } catch {
    localStorage.removeItem(STORAGE_KEY);
    return null;
  }
}

export function storeSession(session: Session): void {
  localStorage.setItem(STORAGE_KEY, JSON.stringify(session));
}

export function clearSession(): void {
  localStorage.removeItem(STORAGE_KEY);
}

api.interceptors.request.use((config) => {
  const session = getStoredSession();
  if (session?.token) {
    config.headers.Authorization = `Bearer ${session.token}`;
  }
  return config;
});

interface LoginResponse {
  data: AuthUser;
  token: string;
}

/** Authenticate and return the user merged with the issued token. */
export async function login(credentials: LoginCredentials): Promise<Session> {
  const { data } = await api.post<LoginResponse>("/v1/auth/login", credentials);
  return { ...data.data, token: data.token };
}

export async function fetchMe(): Promise<AuthUser> {
  const { data } = await api.get<{ data: AuthUser }>("/v1/auth/me");
  return data.data;
}

export async function logout(): Promise<void> {
  try {
    await api.post("/v1/auth/logout");
  } finally {
    clearSession();
  }
}
