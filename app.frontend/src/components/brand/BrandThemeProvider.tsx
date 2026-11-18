import { useMemo } from "react";
import type { ReactNode } from "react";
import { ThemeProvider } from "@mui/material";
import { useAuth } from "../../context/AuthContext";
import { brandedTheme } from "../../theme";

/**
 * Paints the app in the colours of the office being worked in. Before signing
 * in, and for an office with no colours set, it is the base theme.
 */
export default function BrandThemeProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const brand = user?.office?.brand;
  const theme = useMemo(
    () => brandedTheme(brand ? { primary_color: brand.primary_color, accent_color: brand.accent_color } : null),
    [brand],
  );

  return <ThemeProvider theme={theme}>{children}</ThemeProvider>;
}
