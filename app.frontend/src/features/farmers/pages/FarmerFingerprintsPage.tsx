import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Alert, Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import FingerCapture from "../../fingerprint-desk/components/FingerCapture";
import { useScannerBridge } from "../../fingerprint-desk/useScannerBridge";
import { getFarmer, getRecaptureTrail, type RecapturePermit } from "../api";
import type { FarmerRecord } from "../types";

/**
 * One farmer's fingerprints, taken on this PC.
 *
 * For somebody whose fingers were never captured, or not all of them,
 * without waiting for them in the desk queue. The same rules as the desk:
 * confirm it is the right person first. A finger already on file can be
 * taken again only by somebody allowed to recapture (a system
 * administrator); the server holds everybody else to that too.
 */
export default function FarmerFingerprintsPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const { scannerReady } = useScannerBridge();
  const [farmer, setFarmer] = useState<FarmerRecord | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [permit, setPermit] = useState<RecapturePermit | null>(null);

  useEffect(() => {
    getFarmer(id)
      .then(setFarmer)
      .catch(() => setError("Unable to load this beneficiary."));
    // A recapture the office allowed for the fingers lets this desk redo them.
    getRecaptureTrail(id)
      .then((trail) => setPermit(trail.active?.scope.includes("FINGERPRINTS") ? trail.active : null))
      .catch(() => undefined);
  }, [id]);

  return (
    <Box>
      <PageHeader
        title={farmer ? `Fingerprints: ${farmer.full_name}` : "Fingerprints"}
        subtitle="Capture the fingerprints this beneficiary is missing on this computer's scanner."
        crumbs={[
          { label: "Farmers", to: "/farmers" },
          { label: farmer?.full_name ?? "…", to: `/farmers/${id}` },
          { label: "Fingerprints" },
        ]}
      />

      {!scannerReady && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          No fingerprint scanner is ready on this computer. Connect the scanner and confirm that the scanner bridge is
          running (its icon appears next to the clock).
        </Alert>
      )}

      {error && <Alert severity="error">{error}</Alert>}

      {permit && (
        <Alert severity="warning" sx={{ mb: 2 }}>
          Recapture of the fingers allowed{permit.granted_by ? ` by ${permit.granted_by}` : ""}: {permit.reason}. Read the
          full set, then Save: it replaces every finger on file. Nothing changes until you save.
        </Alert>
      )}

      {farmer ? (
        <FingerCapture
          farmer={farmer}
          scannerReady={scannerReady}
          canRecapture={can("farmers.recapture_biometrics")}
          recapturePermitId={permit?.id}
          doneLabel="Back to the farmer"
          onDone={() => navigate(`/farmers/${farmer.id}`)}
        />
      ) : (
        !error && (
          <Box sx={{ display: "grid", placeItems: "center", py: 8 }}>
            <CircularProgress />
          </Box>
        )
      )}
    </Box>
  );
}
