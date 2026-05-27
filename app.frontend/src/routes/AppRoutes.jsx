import React from "react";
import { Routes, Route, Navigate } from "react-router-dom";

import Login from "../pages/Login.jsx";
import Dashboard from "../pages/Dashboard.jsx";
import FarmerRegistration from "../pages/FarmerRegistration.jsx";
import GroupRegistration from "../pages/GroupRegistration.jsx";
import GroupManagement from "../pages/GroupManagement.jsx";
import VoucherAllocation from "../pages/VoucherAllocation.jsx";
import AgroDealerPortal from "../pages/AgroDealerPortal.jsx";
import Reports from "../pages/Reports.jsx";
import UserManagement from "../pages/UserManagement.jsx";

import AppLayout from "../components/AppLayout.jsx";
import ProtectedRoute from "./ProtectedRoute.jsx";

export function AppRoutes() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />

      <Route
        path="/"
        element={
          <ProtectedRoute>
            <AppLayout />
          </ProtectedRoute>
        }
      >
        <Route index element={<Navigate to="/dashboard" replace />} />

        <Route
          path="dashboard"
          element={
            <ProtectedRoute roles={["admin", "officer"]}>
              <Dashboard />
            </ProtectedRoute>
          }
        />

        <Route
          path="groups/register"
          element={
            <ProtectedRoute roles={["admin", "officer"]}>
              <GroupRegistration />
            </ProtectedRoute>
          }
        />
        <Route
          path="groups/manage"
          element={
            <ProtectedRoute roles={["admin", "officer"]}>
              <GroupManagement />
            </ProtectedRoute>
          }
        />

        <Route
          path="farmers/register"
          element={
            <ProtectedRoute roles={["admin", "officer"]}>
              <FarmerRegistration />
            </ProtectedRoute>
          }
        />

        <Route
          path="vouchers/allocate"
          element={
            <ProtectedRoute roles={["admin"]}>
              <VoucherAllocation />
            </ProtectedRoute>
          }
        />

        <Route
          path="dealer"
          element={
            <ProtectedRoute roles={["dealer"]}>
              <AgroDealerPortal />
            </ProtectedRoute>
          }
        />

        <Route
          path="reports"
          element={
            <ProtectedRoute roles={["admin", "officer"]}>
              <Reports />
            </ProtectedRoute>
          }
        />

        <Route
          path="users"
          element={
            <ProtectedRoute roles={["admin"]}>
              <UserManagement />
            </ProtectedRoute>
          }
        />
      </Route>

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
