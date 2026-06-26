import { Box } from "@mui/material";
import logoSrc from "../../assets/logo.png";

interface BrandLogoProps {
  /** Square size in px — the logo is a circular badge so width = height. */
  size?: number;
  /**
   * Wraps the mark on a tinted backdrop when the surface behind it is dark
   * or coloured (the login hero panel). On white surfaces (the topbar) the
   * logo's own light background already blends naturally, so no wrap is
   * needed — leave `tile` false.
   */
  tile?: boolean;
  /** Alt text override — defaults to the programme's full name. */
  alt?: string;
}

/**
 * The SAPP II programme mark — single source of truth so the topbar, login
 * hero, mobile header, and any future print/PDF document use the same file.
 *
 * Why a wrapper instead of a bare `<img>`: the logo is a green circular badge
 * with its own padding; sitting it directly on a coloured background reads
 * fine because of that internal padding, but on the deep-blue login hero we
 * want a soft white halo so the green ring isn't fighting the gradient. The
 * `tile` prop controls that affordance.
 */
export default function BrandLogo({
  size = 36,
  tile = false,
  alt = "SAPP II — Sustainable Agriculture Production Programme",
}: BrandLogoProps) {
  const img = (
    <Box
      component="img"
      src={logoSrc}
      alt={alt}
      sx={{
        width: size,
        height: size,
        display: "block",
        objectFit: "contain",
        // The logo PNG has a transparent background but with subtle anti-
        // aliasing artefacts at the edge of the ring; a tight border-radius
        // crop keeps the silhouette tidy on every surface.
        borderRadius: "50%",
      }}
    />
  );

  if (!tile) return img;

  return (
    <Box
      sx={{
        width: size + 12,
        height: size + 12,
        borderRadius: "50%",
        display: "grid",
        placeItems: "center",
        bgcolor: "rgba(255,255,255,0.96)",
        boxShadow: "0 6px 20px rgba(0,0,0,0.18)",
      }}
    >
      {img}
    </Box>
  );
}
