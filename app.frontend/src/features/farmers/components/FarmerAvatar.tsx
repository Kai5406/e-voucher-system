import { useEffect, useState } from "react";
import { Box } from "@mui/material";
import { getFarmerPhoto } from "../api";

/**
 * The list row's face: a 48x64 thumbnail (about 2 KB) shown at 32x32, or the
 * person's initials when there is no photograph or no grant to see one.
 *
 * Fetched as a blob, like FarmerPhoto, because the image route needs the
 * bearer token. A failed fetch falls back to the initials silently: a list
 * is not the place to explain a missing picture.
 */
export default function FarmerAvatar({
  farmerId,
  initials,
  hasPhoto,
  canSeePhoto,
}: {
  farmerId: string;
  initials: string;
  hasPhoto: boolean;
  canSeePhoto: boolean;
}) {
  const [url, setUrl] = useState<string | null>(null);

  useEffect(() => {
    if (!hasPhoto || !canSeePhoto) return;
    let live = true;
    let objectUrl: string | null = null;
    getFarmerPhoto(farmerId, "thumb")
      .then((blob) => {
        if (!live) return;
        objectUrl = URL.createObjectURL(blob);
        setUrl(objectUrl);
      })
      .catch(() => undefined);
    return () => {
      live = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [farmerId, hasPhoto, canSeePhoto]);

  return (
    <Box
      sx={{
        width: 32,
        height: 32,
        flexShrink: 0,
        borderRadius: "50%",
        overflow: "hidden",
        bgcolor: "rgba(0,110,182,0.12)",
        color: "primary.dark",
        display: "grid",
        placeItems: "center",
        fontSize: 11,
        fontWeight: 700,
        mt: 0.25,
      }}
    >
      {url ? (
        <Box component="img" src={url} alt="" sx={{ width: "100%", height: "100%", objectFit: "cover" }} />
      ) : (
        initials
      )}
    </Box>
  );
}
