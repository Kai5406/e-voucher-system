import { createContext, useCallback, useContext, useMemo, useState } from "react";
import type { ReactNode } from "react";
import type { LoginCredentials, Session } from "../types/auth";
import {
  getStoredSession,
  login as apiLogin,
  logout as apiLogout,
  storeSession,
} from "../lib/api";

interface AuthContextValue {
  user: Session | null;
  loading: boolean;
  /** Resolves with the newly signed-in session so callers can route by user_type. */
  login: (credentials: LoginCredentials) => Promise<Session>;
  logout: () => Promise<void>;
  /**
   * Patch the local session with fresh user fields after a profile update.
   * Preserves the existing token so the user stays signed in.
   */
  updateSessionUser: (fields: Partial<Omit<Session, "token">>) => void;
  /** True if the current user has the named permission (Spatie). */
  can: (permission: string) => boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<Session | null>(() => getStoredSession());
  const [loading, setLoading] = useState(false);

  const login = async (credentials: LoginCredentials): Promise<Session> => {
    setLoading(true);
    try {
      const session = await apiLogin(credentials);
      storeSession(session);
      setUser(session);
      return session;
    } finally {
      setLoading(false);
    }
  };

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

  const can = useCallback(
    (permission: string) => (user?.permissions ?? []).includes(permission),
    [user],
  );

  const value = useMemo<AuthContextValue>(
    () => ({ user, loading, login, logout, updateSessionUser, can }),
    [user, loading, updateSessionUser, can],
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
