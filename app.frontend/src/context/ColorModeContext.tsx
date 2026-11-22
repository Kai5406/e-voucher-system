import { createContext, useContext, useEffect, useMemo, useState } from "react";
import type { ReactNode } from "react";
import { CssBaseline, ThemeProvider } from "@mui/material";
import type { PaletteMode } from "@mui/material";
import { buildTheme } from "../theme";

/**
 * Light, dark, or whatever the computer is set to.
 *
 * The choice is kept in this browser only (localStorage): it is a matter of
 * the screen and the room it is in, not of the account, and an officer on a
 * shared desk PC should not carry their choice to somebody else's laptop.
 */
export type ColorModePreference = "light" | "dark" | "system";

const STORAGE_KEY = "evoucher.colorMode";

interface ColorModeValue {
  /** What the officer picked. */
  preference: ColorModePreference;
  /** What is on screen now. */
  mode: PaletteMode;
  setPreference: (preference: ColorModePreference) => void;
}

const ColorModeContext = createContext<ColorModeValue>({
  preference: "light",
  mode: "light",
  setPreference: () => undefined,
});

function storedPreference(): ColorModePreference {
  try {
    const value = window.localStorage.getItem(STORAGE_KEY);
    return value === "light" || value === "dark" || value === "system" ? value : "light";
  } catch {
    // Storage blocked (private window, locked-down PC): light, as before.
    return "light";
  }
}

function systemPrefersDark(): boolean {
  return typeof window.matchMedia === "function" && window.matchMedia("(prefers-color-scheme: dark)").matches;
}

export function ColorModeProvider({ children }: { children: ReactNode }) {
  const [preference, setPreferenceState] = useState<ColorModePreference>(storedPreference);
  const [systemDark, setSystemDark] = useState(systemPrefersDark);

  // Follow the computer while "system" is picked, including a switch made
  // while the console is open.
  useEffect(() => {
    if (typeof window.matchMedia !== "function") return;
    const query = window.matchMedia("(prefers-color-scheme: dark)");
    const onChange = () => setSystemDark(query.matches);
    query.addEventListener?.("change", onChange);
    return () => query.removeEventListener?.("change", onChange);
  }, []);

  const mode: PaletteMode = preference === "system" ? (systemDark ? "dark" : "light") : preference;

  const value = useMemo<ColorModeValue>(
    () => ({
      preference,
      mode,
      setPreference: (next) => {
        setPreferenceState(next);
        try {
          window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
          // Not kept; it still applies until the page is reloaded.
        }
      },
    }),
    [preference, mode],
  );

  const theme = useMemo(() => buildTheme(mode), [mode]);

  return (
    <ColorModeContext.Provider value={value}>
      <ThemeProvider theme={theme}>
        <CssBaseline enableColorScheme />
        {children}
      </ThemeProvider>
    </ColorModeContext.Provider>
  );
}

export function useColorMode(): ColorModeValue {
  return useContext(ColorModeContext);
}
