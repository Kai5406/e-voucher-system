import React from "react";
import { Routes, Route, Navigate } from "react-router-dom";

import Login from "../pages/Login";
import ChooseOffice from "../pages/ChooseOffice";
import Dashboard from "../pages/Dashboard";
import RedemptionPortalPage from "../features/redemptions/pages/RedemptionPortalPage";
import IdentityCheckPage from "../features/identity-check/pages/IdentityCheckPage";
import FingerprintDeskPage from "../features/fingerprint-desk/pages/FingerprintDeskPage";
import RemoteScannerPage from "../features/remote-scanner/pages/RemoteScannerPage";
import CounterDeskPage from "../features/remote-verify/pages/CounterDeskPage";
import RosterMatchingPage from "../features/roster-matching/pages/RosterMatchingPage";
import FarmerMatchPage from "../features/roster-matching/pages/FarmerMatchPage";
import FarmerFingerprintsPage from "../features/farmers/pages/FarmerFingerprintsPage";
import ProfilePage from "../features/profile/pages/ProfilePage";
import AuditLogPage from "../features/audit/pages/AuditLogPage";
import ReportsIndexPage from "../features/reports/pages/ReportsIndexPage";
import DistrictReachReport from "../features/reports/pages/DistrictReachReport";
import VoucherFunnelReport from "../features/reports/pages/VoucherFunnelReport";
import DealerScorecardReport from "../features/reports/pages/DealerScorecardReport";
import ValidationPipelineReport from "../features/reports/pages/ValidationPipelineReport";
import AppLayout from "../layouts/AppLayout";
import ProtectedRoute from "./ProtectedRoute";
import { resourceRoutes } from "../resources/routes";

export function AppRoutes() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/choose-office" element={<ChooseOffice />} />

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
          path="profile"
          element={
            <ProtectedRoute>
              <ProfilePage />
            </ProtectedRoute>
          }
        />

        <Route
          path="dashboard"
          element={
            <ProtectedRoute permissions={["dashboards.view"]}>
              <Dashboard />
            </ProtectedRoute>
          }
        />

        <Route
          path="dealer"
          element={
            <ProtectedRoute permissions={["redemptions.create"]}>
              <RedemptionPortalPage />
            </ProtectedRoute>
          }
        />

        {/* Gated on the same permission as the endpoint it calls: this screen
            fetches a beneficiary's stored fingerprint, which is the one piece
            of biometric data the API ever hands back. */}
        <Route
          path="identity-check"
          element={
            <ProtectedRoute permissions={["farmers.verify_identity"]}>
              <IdentityCheckPage />
            </ProtectedRoute>
          }
        />

        {/* The same grant as taking a finger on the phone: it is the same act
            of enrolment, done on a PC because the phone's reader would not. */}
        <Route
          path="fingerprint-desk"
          element={
            <ProtectedRoute permissions={["farmers.enrol_biometrics"]}>
              <FingerprintDeskPage />
            </ProtectedRoute>
          }
        />

        {/* Matching: verified people not found on the PMU list. */}
        <Route
          path="matching"
          element={
            <ProtectedRoute permissions={["roster.view"]}>
              <RosterMatchingPage />
            </ProtectedRoute>
          }
        />
        {/* One farmer's fingerprints on this PC: the desk's grant. */}
        <Route
          path="farmers/:id/fingerprints"
          element={
            <ProtectedRoute permissions={["farmers.enrol_biometrics"]}>
              <FarmerFingerprintsPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="matching/:farmerId"
          element={
            <ProtectedRoute permissions={["roster.view"]}>
              <FarmerMatchPage />
            </ProtectedRoute>
          }
        />

        {/* "Send to PC": this computer takes fingers for a paired phone. */}
        <Route
          path="remote-scanner"
          element={
            <ProtectedRoute permissions={["farmers.enrol_biometrics"]}>
              <RemoteScannerPage />
            </ProtectedRoute>
          }
        />

        {/* The counter's "Send to PC": this computer checks a finger for a
            paired dealer phone whose scanner has failed. */}
        <Route
          path="counter-desk"
          element={
            <ProtectedRoute permissions={["redemptions.create"]}>
              <CounterDeskPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="audit"
          element={
            <ProtectedRoute permissions={["audit.view"]}>
              <AuditLogPage />
            </ProtectedRoute>
          }
        />

        <Route
          path="reports"
          element={
            <ProtectedRoute permissions={["reports.view"]}>
              <ReportsIndexPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="reports/district-reach"
          element={
            <ProtectedRoute permissions={["reports.view"]}>
              <DistrictReachReport />
            </ProtectedRoute>
          }
        />
        <Route
          path="reports/voucher-funnel"
          element={
            <ProtectedRoute permissions={["reports.view"]}>
              <VoucherFunnelReport />
            </ProtectedRoute>
          }
        />
        <Route
          path="reports/dealer-scorecard"
          element={
            <ProtectedRoute permissions={["reports.view"]}>
              <DealerScorecardReport />
            </ProtectedRoute>
          }
        />
        <Route
          path="reports/validation-pipeline"
          element={
            <ProtectedRoute permissions={["reports.view"]}>
              <ValidationPipelineReport />
            </ProtectedRoute>
          }
        />

        {resourceRoutes()}
      </Route>

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
