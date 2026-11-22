import { alpha, createTheme, lighten } from "@mui/material/styles";
import type { PaletteMode } from "@mui/material";
import type { Theme } from "@mui/material/styles";

/** Manrope drives the UI/body; Albert Sans gives headings their character. */
const bodyFont = '"Manrope", "Segoe UI", Roboto, system-ui, sans-serif';
const displayFont = '"Albert Sans", "Manrope", "Segoe UI", system-ui, sans-serif';

/** Ink: the colour borders and tints are mixed from. Dark green on light, pale on dark. */
const INK = { light: "28,43,31", dark: "226,236,229" } as const;

/**
 * SAPP II / Ministry of Agriculture / IFAD identity, tuned for a premium,
 * shadcn-like admin feel: compact inputs, soft borders, focus ring, refined
 * typography.
 *
 * Palette intent — Primary is UNDP blue (#006eb6) to align with donor
 * branding; the SAPP II programme mark is green, so `success` is tuned to
 * the same green family (#2e7d32 / #4caf50) and used deliberately wherever
 * affirmative state is communicated (validated, allocated, audit success,
 * stat tiles). Maize (#f9a825) is the warm accent for highlights and
 * the active-row rail on tables. The result reads as "UNDP blue product,
 * SAPP II green programme" rather than two brands shouting past each other.
 */
/**
 * Dark mode (2026-11-22) keeps the same identity: the same blue, maize and
 * programme green, lifted a step so they read on a dark surface, over a
 * green-tinted charcoal rather than pure black.
 */
function paletteFor(mode: PaletteMode) {
  if (mode === "dark") {
    return {
      mode,
      primary: { main: "#4a9fdb", dark: "#006eb6", light: "#82c0ec", contrastText: "#0b1a26" },
      secondary: { main: "#f9a825" },
      success: { main: "#66bb6a", dark: "#2e7d32", light: "#81c784", contrastText: "#0c1a0d" },
      background: { default: "#0f1512", paper: "#17201b" },
      text: { primary: "#e2ece5", secondary: "#9db3a5" },
      divider: `rgba(${INK.dark},0.12)`,
    } as const;
  }

  return {
    mode,
    primary: { main: "#006eb6", dark: "#004f88", light: "#4a9fdb", contrastText: "#ffffff" },
    secondary: { main: "#f9a825" },
    // Tuned to the SAPP II logo green so validate/redeem/success surfaces
    // echo the programme mark without us hand-coding hex strings.
    success: { main: "#2e7d32", dark: "#1b5e20", light: "#4caf50", contrastText: "#ffffff" },
    background: { default: "#f1f5f9", paper: "#ffffff" },
    text: { primary: "#1c2b1f", secondary: "#5d6f62" },
    divider: `rgba(${INK.light},0.10)`,
  } as const;
}

/** The console theme in light or dark. */
export function buildTheme(mode: PaletteMode = "light"): Theme {
  const ink = INK[mode];
  const borderSoft = `rgba(${ink},0.16)`;

  return createTheme({
  palette: paletteFor(mode),
  shape: { borderRadius: 6 },
  typography: {
    fontFamily: bodyFont,
    h1: { fontFamily: displayFont, fontWeight: 800 },
    h2: { fontFamily: displayFont, fontWeight: 800 },
    h3: { fontFamily: displayFont, fontWeight: 800, letterSpacing: -0.5 },
    h4: { fontFamily: displayFont, fontWeight: 800, letterSpacing: -0.3 },
    h5: { fontFamily: displayFont, fontWeight: 700, letterSpacing: -0.2, fontSize: "1.25rem" },
    h6: { fontFamily: displayFont, fontWeight: 700 },
    subtitle1: { fontWeight: 600 },
    body2: { fontSize: 14 },
    button: { textTransform: "none", fontWeight: 600 },
  },
  components: {
    MuiButton: {
      defaultProps: { disableElevation: true },
      styleOverrides: { root: { borderRadius: 8 } },
    },
    MuiPaper: { styleOverrides: { root: { backgroundImage: "none" } } },
    MuiCard: {
      defaultProps: { elevation: 0 },
      styleOverrides: { root: { border: `1px solid rgba(${ink},0.08)`, borderRadius: 12 } },
    },
    MuiAppBar: { defaultProps: { color: "default" } },
    MuiListItemButton: { styleOverrides: { root: { borderRadius: 6 } } },
    MuiTextField: { defaultProps: { size: "small" } },
    MuiOutlinedInput: {
      styleOverrides: {
        root: ({ theme }) => ({
          borderRadius: 8,
          backgroundColor: theme.palette.background.paper,
          fontSize: 14,
          transition: "box-shadow .15s ease, border-color .15s ease",
          "& .MuiOutlinedInput-notchedOutline": { borderColor: borderSoft },
          "&:hover .MuiOutlinedInput-notchedOutline": { borderColor: `rgba(${ink},0.30)` },
          "&.Mui-focused .MuiOutlinedInput-notchedOutline": {
            borderColor: theme.palette.primary.main,
            borderWidth: 1,
          },
          "&.Mui-focused": { boxShadow: `0 0 0 3px ${alpha(theme.palette.primary.main, 0.15)}` },
        }),
        input: { padding: "9px 12px" },
        inputSizeSmall: { padding: "9px 12px" },
      },
    },
    MuiMenuItem: { styleOverrides: { root: { fontSize: 14 } } },
    MuiChip: { styleOverrides: { root: { borderRadius: 6, fontWeight: 600 } } },
  },
  });
}

/** The light theme: the default, and what the tests render with. */
export const theme = buildTheme("light");

/**
 * The theme in an office's own colours. Donors want their programme to look
 * like theirs, so the main and accent colours follow the office being worked
 * in. Everything else (type, shapes, density) stays the same for every office.
 * Today's colours return the base theme itself.
 */
export function brandedTheme(
  brand?: { primary_color: string; accent_color: string } | null,
  mode: PaletteMode = "light",
): Theme {
  const base = mode === "light" ? theme : buildTheme(mode);
  if (!brand || (brand.primary_color.toLowerCase() === "#006eb6" && brand.accent_color.toLowerCase() === "#f9a825")) {
    return base;
  }

  // On dark, an office's own colour is lightened a step so text and icons in
  // it stay readable; the light theme uses it as given.
  const primary = mode === "dark" ? lighten(brand.primary_color, 0.3) : brand.primary_color;

  return createTheme(base, {
    palette: {
      primary: base.palette.augmentColor({ color: { main: primary, contrastText: mode === "dark" ? "#0b1a26" : "#ffffff" } }),
      secondary: base.palette.augmentColor({ color: { main: brand.accent_color } }),
    },
  });
}
