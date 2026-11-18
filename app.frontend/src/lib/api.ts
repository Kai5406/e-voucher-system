import axios from "axios";
import type {
  AuthUser,
  AuthenticatorEnrolment,
  LoginChallenge,
  LoginCredentials,
  LoginResult,
  Session,
  TwoFactorChannel,
  TwoFactorStatus,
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
    // The sign-in has no office (a person in two offices on an old session):
    // send them to choose one rather than showing a broken page.
    const code = axios.isAxiosError(error) ? (error.response?.data as { code?: string } | undefined)?.code : undefined;
    if (axios.isAxiosError(error) && error.response?.status === 409 && code === "choose_office") {
      const session = getStoredSession();
      if (session) storeSession({ ...session, office: null });
      if (!window.location.pathname.startsWith("/choose-office")) {
        window.location.assign("/choose-office");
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

/**
 * Work in another office. The sign-in moves there: from the next request,
 * every list, role and permission is that office's.
 */
export async function chooseOffice(officeId: string): Promise<AuthUser> {
  const { data } = await api.post<{ data: AuthUser }>("/v1/auth/office", { office_id: officeId });
  return data.data;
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

/* ───────────────────────── second factor ──────────────────────────── */

/**
 * Answer the challenge a different way, without retyping the password.
 *
 * Returns a NEW challenge: the old one is consumed server-side, so the caller
 * must replace the one it is holding rather than keep both.
 */
export async function switchChallengeChannel(
  challengeId: string,
  channel: TwoFactorChannel,
): Promise<LoginChallenge> {
  const { data } = await api.post<ChallengeResponse>("/v1/auth/login/channel", {
    challenge_id: challengeId,
    channel,
  });

  return data.challenge;
}

/** What this account has set up, and what this server can actually deliver. */
export async function fetchTwoFactorStatus(): Promise<TwoFactorStatus> {
  const { data } = await api.get<TwoFactorStatus>("/v1/auth/two-factor");

  return data;
}

/** Step one of enrolling an authenticator app. */
export async function startAuthenticatorEnrolment(): Promise<AuthenticatorEnrolment> {
  const { data } = await api.post<AuthenticatorEnrolment>(
    "/v1/auth/two-factor/authenticator",
  );

  return data;
}

/**
 * Step two: prove the app works. The recovery codes come back exactly once —
 * the caller must show them before navigating away, because they cannot be
 * fetched again, only replaced.
 */
export async function confirmAuthenticatorEnrolment(code: string): Promise<string[]> {
  const { data } = await api.post<{ recovery_codes: string[] }>(
    "/v1/auth/two-factor/authenticator/confirm",
    { code },
  );

  return data.recovery_codes;
}

/** Turn the authenticator off. Needs the password. */
export async function disableAuthenticator(password: string): Promise<void> {
  await api.delete("/v1/auth/two-factor/authenticator", { data: { password } });
}

/** Replace the recovery codes, invalidating the old set. */
export async function regenerateRecoveryCodes(password: string): Promise<string[]> {
  const { data } = await api.post<{ recovery_codes: string[] }>(
    "/v1/auth/two-factor/recovery-codes",
    { password },
  );

  return data.recovery_codes;
}
