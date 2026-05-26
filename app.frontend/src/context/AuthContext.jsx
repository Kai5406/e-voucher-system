import React, { createContext, useContext, useEffect, useMemo, useState } from "react";
import { apiGet } from "../services/api.js";

const AuthContext = createContext(null);
const STORAGE_KEY = "evoucher_auth";

/**
 * V2 note:
 * - Demo login still works without passwords
 * - If you later connect a real backend, swap login() to call your auth endpoint and store JWT
 */
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);

  useEffect(() => {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (raw) {
      try {
        setUser(JSON.parse(raw));
      } catch {
        localStorage.removeItem(STORAGE_KEY);
      }
    }
  }, []);

  const login = async ({ username, role }) => {
    // If mock API is enabled, you can also validate user exists in the mock "users" table.
    // (This is optional; we keep it permissive so demo always works.)
    try {
      await apiGet("/users"); // warm up mock db; no-op for real API if endpoint exists
    } catch {}

    const fakeUser = {
      username,
      role, // "admin" | "officer" | "dealer"
      token: "demo-token"
    };
    localStorage.setItem(STORAGE_KEY, JSON.stringify(fakeUser));
    setUser(fakeUser);
  };

  const logout = () => {
    localStorage.removeItem(STORAGE_KEY);
    setUser(null);
  };

  const value = useMemo(() => ({ user, login, logout }), [user]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  return useContext(AuthContext);
}
