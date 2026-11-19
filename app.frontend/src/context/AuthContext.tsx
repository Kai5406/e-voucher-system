import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import type { ReactNode } from "react";
import type { LoginChallenge, LoginCredentials, LoginResult, Session } from "../types/auth";
import {
  chooseOffice as apiChooseOffice,
  fetchMe,
  getStoredSession,
  login as apiLogin,
  logout as apiLogout,
  resendLoginChallenge as apiResendChallenge,
  storeSession,
  verifyLoginChallenge as apiVerifyChallenge,
} from "../lib/api";

interface AuthContextValue {
  user: Session | null;
  loading: boolean;
  /**
   * Start a sign-in. Resolves either with a session (device already bound) or
   * with a one-time-code challenge that must be answered by `verifyChallenge`.
   * A challenge deliberately does NOT set the session — until the code is
   * accepted the caller is not signed in.
   */
  login: (credentials: LoginCredentials) => Promise<LoginResult>;
  /** Answer a challenge. Resolves with the session so callers can route on it. */
  verifyChallenge: (challengeId: string, code: string) => Promise<Session>;
  /** Ask for a fresh code on a challenge already in flight. */
  resendChallenge: (challengeId: string) => Promise<LoginChallenge>;
  logout: () => Promise<void>;
  /**
   * Patch the local session with fresh user fields after a profile update.
   * Preserves the existing token so the user stays signed in.
   */
  updateSessionUser: (fields: Partial<Omit<Session, "token">>) => void;
  /** True if the current user has the named permission (Spatie). */
  can: (permission: string) => boolean;
  /**
   * Work in another office. The page then reloads, so nothing loaded for
   * the office before is left on screen.
   */
  chooseOffice: (officeId: string) => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<Session | null>(() => getStoredSession());
  const [loading, setLoading] = useState(false);

  const login = async (credentials: LoginCredentials): Promise<LoginResult> => {
    setLoading(true);
    try {
      const result = await apiLogin(credentials);

      // Only an authenticated result becomes a session. Storing anything on a
      // challenge would let the app render as signed-in on the strength of a
      // password alone, which is the whole thing the second factor prevents.
      if (result.status === "authenticated") {
        storeSession(result.session);
        setUser(result.session);
      }

      return result;
    } finally {
      setLoading(false);
    }
  };

  const verifyChallenge = async (challengeId: string, code: string): Promise<Session> => {
    setLoading(true);
    try {
      const session = await apiVerifyChallenge(challengeId, code);
      storeSession(session);
      setUser(session);
      return session;
    } finally {
      setLoading(false);
    }
  };

  const resendChallenge = async (challengeId: string) => apiResendChallenge(challengeId);

  const logout = async () => {
    await apiLogout();
    setUser(null);
  };

  const updateSessionUser = useCallback((fields: Partial<Omit<Session, "token">>) => {
    setUser((prev) => {
      if (!prev) return prev;
      const next: Session = { ...prev, ...fields, token: prev.token };
      storeSession(next);
      return next;
    });
  }, []);

  // Roles and permissions were read only at sign-in, so a grant added later
  // (a deploy, or the role matrix) stayed hidden until the person signed out
  // and in again (2026-11-19: "Allow recapture" missing for an admin). Read
  // them again when the app opens and whenever the tab comes back into view.
  const signedIn = user !== null;
  useEffect(() => {
    if (!signedIn) return;
    const refresh = () => {
      fetchMe()
        .then((fresh) => updateSessionUser(fresh))
        // Offline, or the sign-in ended: the api layer handles a 401; the
        // stored session simply stays as it was otherwise.
        .catch(() => undefined);
    };
    refresh();
    const onVisible = () => {
      if (document.visibilityState === "visible") refresh();
    };
    document.addEventListener("visibilitychange", onVisible);
    return () => document.removeEventListener("visibilitychange", onVisible);
  }, [signedIn, updateSessionUser]);

  const can = useCallback(
    (permission: string) => (user?.permissions ?? []).includes(permission),
    [user],
  );

  const chooseOffice = useCallback(async (officeId: string) => {
    const fresh = await apiChooseOffice(officeId);
    const stored = getStoredSession();
    if (!stored) return;
    storeSession({ ...stored, ...fresh, token: stored.token });
    // A full reload, not a state update: every list, filter and cached row
    // on screen belongs to the office being left.
    window.location.assign("/");
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({ user, loading, login, verifyChallenge, resendChallenge, logout, updateSessionUser, can, chooseOffice }),
    [user, loading, updateSessionUser, can, chooseOffice],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error("useAuth must be used within an AuthProvider");
  }
  return ctx;
}
