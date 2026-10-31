import { useEffect, useState } from "react";
import { Box, CircularProgress, Typography } from "@mui/material";
import PersonOutlineIcon from "@mui/icons-material/esm/PersonOutline";
import { getFarmerPhoto } from "../api";

/**
 * The beneficiary's photograph.
 *
 * The picture backs up the fingerprint. It is not matched against anything —
 * PMU asked for a photograph, not for face recognition — and what it does is
 * let a person settle the cases the matcher cannot: a worn fingertip, a
 * disputed hand-over, an audit months later with nobody left who was there.
 *
 * Fetched as a blob rather than put in an `<img src>`. The image route is
 * behind `farmers.view_photo` and needs the bearer token, and a plain `src`
 * sends no Authorization header — it would 401 and render a broken-image icon
 * with no explanation. Fetching it also means the URL is never something that
 * can be pasted into a chat and opened by somebody without the grant.
 */
export default function FarmerPhoto({
  farmerId,
  hasPhoto,
  capturedAt,
  width = 180,
}: {
  farmerId: string;
  hasPhoto: boolean;
  capturedAt?: string | null;
  width?: number;
}) {
  const [url, setUrl] = useState<string | null>(null);
  const [state, setState] = useState<"idle" | "loading" | "failed">("idle");

  useEffect(() => {
    if (!hasPhoto) return;

    let revoked = false;
    let objectUrl: string | null = null;

    setState("loading");

    getFarmerPhoto(farmerId)
      .then((blob) => {
        if (revoked) return;
        objectUrl = URL.createObjectURL(blob);
        setUrl(objectUrl);
        setState("idle");
      })
      .catch(() => {
        if (!revoked) setState("failed");
      });

    return () => {
      revoked = true;
      // An object URL holds the blob in memory until it is revoked. On a page
      // somebody clicks through fifty beneficiaries on, leaking one per
      // beneficiary is fifty faces still in the tab.
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [farmerId, hasPhoto]);

  const height = Math.round((width * 4) / 3);

  return (
    <Box>
      <Box
        sx={{
          width,
          height,
          borderRadius: 1,
          border: 1,
          borderColor: "divider",
          bgcolor: "action.hover",
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          overflow: "hidden",
        }}
      >
        {!hasPhoto ? (
          <PersonOutlineIcon sx={{ fontSize: 44, color: "text.disabled" }} />
        ) : state === "loading" ? (
          <CircularProgress size={22} />
        ) : state === "failed" ? (
          <PersonOutlineIcon sx={{ fontSize: 44, color: "error.light" }} />
        ) : (
          <Box
            component="img"
            src={url ?? undefined}
            alt="Beneficiary photograph"
            sx={{ width: "100%", height: "100%", objectFit: "cover" }}
          />
        )}
      </Box>

      <Typography sx={{ fontSize: 11, color: "text.secondary", mt: 0.75 }}>
        {!hasPhoto
          ? "No photograph on file."
          : state === "failed"
            ? "Photograph unavailable. You may not have permission to view photographs, or the file is missing."
            : capturedAt
              ? `Taken ${new Date(capturedAt).toLocaleDateString()}`
              : "On file."}
      </Typography>
    </Box>
  );
}
