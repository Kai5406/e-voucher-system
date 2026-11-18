import type { ReactNode } from "react";
import { Navigate } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { isVisibleToUser } from "../lib/authz";

interface ProtectedRouteProps {
  children: ReactNode;
  permissions?: string[];
}

/**
 * Guards a route by permissions only. No permissions = any authenticated user.
 * Admin sails through everything via Gate::before on the backend (mirrored in
 * the session's `permissions` list).
 */
export default function ProtectedRoute({ children, permissions }: ProtectedRouteProps) {
  const { user, can } = useAuth();

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  // Signed in to two or more offices and none chosen yet. Undefined (a
  // session from before offices) is a person with one office: let it through.
  if (user.office === null) {
    return <Navigate to="/choose-office" replace />;
  }

  if (!isVisibleToUser({ permissions }, can)) {
    return <Navigate to="/dashboard" replace />;
  }

  return <>{children}</>;
}
