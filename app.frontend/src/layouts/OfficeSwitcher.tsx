import { useState } from "react";
import { Avatar, Box, Button, CircularProgress, ListItemIcon, ListItemText, Menu, MenuItem, Typography } from "@mui/material";
import ApartmentIcon from "@mui/icons-material/esm/Apartment";
import CheckIcon from "@mui/icons-material/esm/Check";
import ExpandMoreIcon from "@mui/icons-material/esm/ExpandMore";
import { useAuth } from "../context/AuthContext";
import type { Office } from "../types/auth";

/**
 * The office being worked in, always in view in the top bar, and the one
 * place to change it.
 *
 * Two programmes look alike, and work done in the wrong one is work for the
 * wrong donor, so the name is never hidden. With one office it is a plain
 * label; with two or more it opens the list.
 */
export default function OfficeSwitcher() {
  const { user, chooseOffice } = useAuth();
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const current = user?.office;
  if (!current) return null;

  const offices = user?.offices ?? [];
  const switchable = offices.length > 1;

  const pick = async (office: Office) => {
    if (office.id === current.id) {
      setAnchor(null);
      return;
    }
    setBusy(office.id);
    try {
      // Reloads the page in the other office.
      await chooseOffice(office.id);
    } catch {
      setBusy(null);
    }
  };

  return (
    <>
      <Button
        onClick={switchable ? (e) => setAnchor(e.currentTarget) : undefined}
        disableRipple={!switchable}
        aria-label={switchable ? `Office: ${current.name}. Change office` : `Office: ${current.name}`}
        aria-haspopup={switchable ? "menu" : undefined}
        startIcon={<ApartmentIcon sx={{ fontSize: 18 }} />}
        endIcon={switchable ? <ExpandMoreIcon /> : undefined}
        variant="outlined"
        color="primary"
        size="small"
        sx={{
          fontWeight: 800,
          letterSpacing: 0.3,
          borderRadius: 999,
          px: 1.5,
          cursor: switchable ? "pointer" : "default",
          "&:hover": switchable ? undefined : { bgcolor: "transparent" },
        }}
      >
        {current.name}
      </Button>

      <Menu
        anchorEl={anchor}
        open={Boolean(anchor)}
        onClose={() => setAnchor(null)}
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
        transformOrigin={{ vertical: "top", horizontal: "right" }}
        slotProps={{ paper: { sx: { minWidth: 260 } } }}
      >
        <Box sx={{ px: 2, pt: 1, pb: 0.5 }}>
          <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
            Work in
          </Typography>
        </Box>
        {offices.map((office) => (
          <MenuItem key={office.id} onClick={() => void pick(office)} disabled={busy !== null} selected={office.id === current.id}>
            <ListItemIcon>
              <Avatar
                variant="rounded"
                src={office.brand.donor_logo_url ?? undefined}
                sx={{ width: 28, height: 28, fontSize: 11, fontWeight: 800, bgcolor: office.brand.primary_color, "& img": { objectFit: "contain" } }}
              >
                {office.code.slice(0, 2).toUpperCase()}
              </Avatar>
            </ListItemIcon>
            <ListItemText
              primary={office.name}
              secondary={office.brand.programme_line}
              primaryTypographyProps={{ fontWeight: 700, fontSize: 14 }}
              secondaryTypographyProps={{ fontSize: 12 }}
              sx={{ ml: 1 }}
            />
            {busy === office.id ? (
              <CircularProgress size={16} sx={{ ml: 1 }} />
            ) : office.id === current.id ? (
              <CheckIcon fontSize="small" color="primary" sx={{ ml: 1 }} />
            ) : null}
          </MenuItem>
        ))}
      </Menu>
    </>
  );
}
