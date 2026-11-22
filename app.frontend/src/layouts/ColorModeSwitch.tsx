import { useState } from "react";
import { IconButton, ListItemIcon, ListItemText, Menu, MenuItem, Tooltip } from "@mui/material";
import DarkModeIcon from "@mui/icons-material/esm/DarkMode";
import LightModeIcon from "@mui/icons-material/esm/LightMode";
import SettingsBrightnessIcon from "@mui/icons-material/esm/SettingsBrightness";
import CheckIcon from "@mui/icons-material/esm/Check";
import { useColorMode, type ColorModePreference } from "../context/ColorModeContext";

const CHOICES: { value: ColorModePreference; label: string; icon: JSX.Element }[] = [
  { value: "light", label: "Light", icon: <LightModeIcon fontSize="small" /> },
  { value: "dark", label: "Dark", icon: <DarkModeIcon fontSize="small" /> },
  { value: "system", label: "Same as this computer", icon: <SettingsBrightnessIcon fontSize="small" /> },
];

/** Light, dark, or follow the computer. Kept in this browser. */
export default function ColorModeSwitch() {
  const { preference, mode, setPreference } = useColorMode();
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);

  return (
    <>
      <Tooltip title="Light or dark">
        <IconButton aria-label="Light or dark" onClick={(e) => setAnchor(e.currentTarget)} size="small">
          {mode === "dark" ? <DarkModeIcon fontSize="small" /> : <LightModeIcon fontSize="small" />}
        </IconButton>
      </Tooltip>
      <Menu
        anchorEl={anchor}
        open={Boolean(anchor)}
        onClose={() => setAnchor(null)}
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
        transformOrigin={{ vertical: "top", horizontal: "right" }}
      >
        {CHOICES.map((choice) => (
          <MenuItem
            key={choice.value}
            selected={preference === choice.value}
            onClick={() => {
              setPreference(choice.value);
              setAnchor(null);
            }}
          >
            <ListItemIcon>{choice.icon}</ListItemIcon>
            <ListItemText>{choice.label}</ListItemText>
            {preference === choice.value && <CheckIcon fontSize="small" sx={{ ml: 2 }} />}
          </MenuItem>
        ))}
      </Menu>
    </>
  );
}
