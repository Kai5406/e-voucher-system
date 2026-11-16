import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Box, Button, Card, CardContent, Chip, LinearProgress, Stack, Typography } from "@mui/material";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";
import { listFingerprints, type FingerprintsOnFile } from "../api";

const VIA_LABEL: Record<string, string> = {
  HANDSET: "Phone",
  DESK: "Fingerprint desk",
  REMOTE_PC: "Remote scanner",
};

/**
 * What is on file for this person's fingers: which, how good, where and by
 * whom each was taken. Never the template itself; the server does not send
 * it in this list.
 */
export default function FingerprintsCard({
  farmerId,
  canCapture,
  canRecapture,
}: {
  farmerId: string;
  canCapture: boolean;
  canRecapture: boolean;
}) {
  const navigate = useNavigate();
  const [data, setData] = useState<FingerprintsOnFile | null>(null);

  useEffect(() => {
    listFingerprints(farmerId)
      .then(setData)
      .catch(() => undefined);
  }, [farmerId]);

  const have = data?.prints.length ?? 0;
  const need = data?.required ?? 3;
  const complete = have >= need;
  const showButton = canCapture && (!complete || canRecapture);

  return (
    <Card>
      <CardContent sx={{ p: 3 }}>
        <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 2 }}>
          <Stack direction="row" spacing={1} alignItems="center">
            <FingerprintIcon sx={{ fontSize: 18, color: "text.secondary" }} />
            <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
              Fingerprints
            </Typography>
            {data && (
              <Chip
                size="small"
                color={have === 0 ? "error" : complete ? "success" : "warning"}
                label={have === 0 ? "None taken" : `${have} of ${need}`}
                sx={{ fontSize: 11, height: 22 }}
              />
            )}
          </Stack>
          {showButton && (
            <Button
              size="small"
              variant={complete ? "text" : "contained"}
              startIcon={<FingerprintIcon sx={{ fontSize: 16 }} />}
              onClick={() => navigate(`/farmers/${farmerId}/fingerprints`)}
            >
              {complete ? "Recapture" : "Capture fingerprints"}
            </Button>
          )}
        </Stack>

        {data === null ? (
          <LinearProgress />
        ) : have === 0 ? (
          <Typography sx={{ fontSize: 13, color: "text.secondary" }}>
            No fingerprints on file. This person cannot be verified by fingerprint at a counter until they are taken.
          </Typography>
        ) : (
          <Stack spacing={1.25}>
            {data.prints.map((print) => (
              <Box
                key={print.finger}
                sx={{ display: "grid", gridTemplateColumns: { xs: "1fr", sm: "130px 120px 1fr" }, gap: 1.5, alignItems: "center" }}
              >
                <Typography sx={{ fontWeight: 600, fontSize: 14 }}>{print.finger_label}</Typography>
                <Box>
                  <LinearProgress
                    variant="determinate"
                    value={Math.max(0, Math.min(100, print.quality ?? 0))}
                    color={print.strong ? "success" : "warning"}
                    sx={{ height: 6, borderRadius: 3 }}
                  />
                  <Typography sx={{ fontSize: 11, color: "text.secondary", mt: 0.25 }}>
                    Quality {print.quality ?? "—"}
                    {print.strong ? "" : " · weak, retake advised"}
                  </Typography>
                </Box>
                <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                  {[
                    print.captured_via ? (VIA_LABEL[print.captured_via] ?? print.captured_via) : null,
                    print.captured_by?.name ?? null,
                    print.captured_at ? new Date(print.captured_at).toLocaleString() : null,
                  ]
                    .filter(Boolean)
                    .join(" · ")}
                </Typography>
              </Box>
            ))}
            {data.missing.length > 0 && !complete && (
              <Typography sx={{ fontSize: 12.5, color: "text.secondary", pt: 0.5 }}>
                Still needed: {data.missing.slice(0, need - have).map((f) => f.replace(/_/g, " ").toLowerCase()).join(", ")}
              </Typography>
            )}
          </Stack>
        )}
      </CardContent>
    </Card>
  );
}
