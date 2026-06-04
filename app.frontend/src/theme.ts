import { alpha, createTheme } from "@mui/material/styles";

/** Manrope drives the UI/body; Albert Sans gives headings their character. */
const bodyFont = '"Manrope", "Segoe UI", Roboto, system-ui, sans-serif';
const displayFont = '"Albert Sans", "Manrope", "Segoe UI", system-ui, sans-serif';
const borderSoft = "rgba(28,43,31,0.16)";

/**
 * SAPP II / Ministry of Agriculture identity, tuned for a premium, shadcn-like
 * admin feel: compact inputs, soft borders, a focus ring, refined typography.
 * The theme is the single source of the app's feel.
 */
export const theme = createTheme({
  palette: {
    mode: "light",
    primary: { main: "#2e7d32", dark: "#1b5e20", light: "#60ad5e", contrastText: "#ffffff" },
    secondary: { main: "#f9a825" },
    background: { default: "#f3f6f3", paper: "#ffffff" },
    text: { primary: "#1c2b1f", secondary: "#5d6f62" },
    divider: "rgba(28,43,31,0.10)",
  },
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
      styleOverrides: { root: { border: "1px solid rgba(28,43,31,0.08)", borderRadius: 12 } },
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
          "&:hover .MuiOutlinedInput-notchedOutline": { borderColor: "rgba(28,43,31,0.30)" },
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
