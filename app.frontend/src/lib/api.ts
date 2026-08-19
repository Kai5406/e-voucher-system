import axios from "axios";
import type {
  AuthUser,
  LoginChallenge,
  LoginCredentials,
  LoginResult,
  Session,
} from "../types/auth";

const STORAGE_KEY = "evoucher_auth";

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? "https://e-voucher-backend.test/api",
  headers: { Accept: "application/json" },
});

export function getStoredSession(): Session | null {
  const raw = localStorage.getItem(STORAGE_KEY);
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw) as Partial<Session> | null;

    // A stored value missing a token or a name is not a session — it is debris
    // from a login that half-completed. Treating it as one is what let an
    // undefined user reach the topbar and crash the whole app on every load,
    // with no way out because the bad value survived the refresh. Discard it
    // and let the user sign in again.
    if (!parsed?.token || !parsed.name) {
      localStorage.removeItem(STORAGE_KEY);
      return null;
    }

    return parsed as Session;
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

/**
 * A 401 means the token is gone — expired, or revoked because the device was
 * released after a handset was lost. Tokens now expire, so this is routine
 * rather than exceptional, and without it the app keeps a dead session in
 * localStorage and every page quietly fails to load with no explanation.
 *
 * A hard navigation rather than a router push: the session is gone, so every
 * piece of in-memory state derived from it should go with it.
 */
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      clearSession();
      if (!window.location.pathname.startsWith("/login")) {
        window.location.assign("/login");
      }
    }
    return Promise.reject(error);
  },
);

interface LoginResponse {
  data: AuthUser;
  token: string;
}

interface ChallengeResponse {
  message: string;
  challenge: LoginChallenge;
}

/**
 * Start a sign-in.
 *
 * Answers 200 with a session when the device is already bound, or 202 with a
 * one-time-code challenge when it is not. Both are successful HTTP responses,
 * so the status has to be inspected — reading `data.token` off a 202 yields
 * undefined and quietly produces a broken session.
 */
export async function login(credentials: LoginCredentials): Promise<LoginResult> {
  const response = await api.post<LoginResponse | ChallengeResponse>(
    "/v1/auth/login",
    credentials,
  );

  if (response.status === 202) {
    const body = response.data as ChallengeResponse;
    return { status: "challenge", challenge: body.challenge, message: body.message };
  }

  return { status: "authenticated", session: toSession(response.data as LoginResponse) };
}

/** Answer a one-time-code challenge and receive the session. */
export async function verifyLoginChallenge(
  challengeId: string,
  code: string,
): Promise<Session> {
  const { data } = await api.post<LoginResponse>("/v1/auth/login/verify", {
    challenge_id: challengeId,
    code,
  });

  return toSession(data);
}

/** Ask for a fresh code on a challenge already in flight. */
export async function resendLoginChallenge(challengeId: string): Promise<LoginChallenge> {
  const { data } = await api.post<ChallengeResponse>("/v1/auth/login/resend", {
    challenge_id: challengeId,
  });

  return data.challenge;
}

function toSession(body: LoginResponse): Session {
  return { ...body.data, token: body.token };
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
