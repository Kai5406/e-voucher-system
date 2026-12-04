import { useState } from "react";
import type { MouseEvent } from "react";
import {
  AppBar,
  Avatar,
  Box,
  Divider,
  IconButton,
  ListItemIcon,
  Menu,
  MenuItem,
  Stack,
  Toolbar,
  Typography,
} from "@mui/material";
import LogoutIcon from "@mui/icons-material/esm/Logout";
import MenuIcon from "@mui/icons-material/esm/Menu";
import PersonOutlineIcon from "@mui/icons-material/esm/PersonOutline";
import { useNavigate } from "react-router-dom";
import BrandLogo from "../components/brand/BrandLogo";
import { useAuth } from "../context/AuthContext";
import ActiveSeasonChip from "./ActiveSeasonChip";
import { TOPBAR_HEIGHT } from "./constants";
import ColorModeSwitch from "./ColorModeSwitch";
import OfficeSwitcher from "./OfficeSwitcher";

/**
 * Two-letter avatar label. Tolerates a missing name: the topbar renders on
 * every authenticated page, so throwing here takes down the whole app with no
 * route back — exactly what happened when a half-completed sign-in stored a
 * session without a user on it.
 */
function initials(name?: string | null): string {
  return (name ?? "")
    .split(" ")
    .map((part) => part[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase() || "?";
}

export default function Topbar({ onMenuClick }: { onMenuClick?: () => void }) {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const brand = user?.office?.brand;

  return (
    <AppBar
      position="fixed"
      elevation={0}
      sx={{
        height: TOPBAR_HEIGHT,
        bgcolor: "background.paper",
        color: "text.primary",
        borderBottom: 1,
        borderColor: "divider",
        zIndex: (t) => t.zIndex.drawer + 1,
      }}
    >
      <Toolbar sx={{ height: TOPBAR_HEIGHT, gap: 1.5 }}>
        {/* Phones and small tablets: the sidebar is hidden, so this opens it. */}
        {onMenuClick && (
          <IconButton
            edge="start"
            aria-label="Open menu"
            onClick={onMenuClick}
            sx={{ display: { xs: "inline-flex", md: "none" } }}
          >
            <MenuIcon />
          </IconButton>
        )}
        {/* Brand cluster — SAPP II mark + product wordmark. The logo's white
            background blends into the topbar's `background.paper`; the
            text rhymes the green SAPP II with the UNDP-blue product name. */}
        <Stack
          direction="row"
          spacing={1.25}
          alignItems="center"
          onClick={() => navigate("/")}
          sx={{ cursor: "pointer", py: 0.5, pr: 1, borderRadius: 1.5, "&:hover": { bgcolor: "action.hover" } }}
        >
          <BrandLogo size={36} />
          <Box sx={{ lineHeight: 1.1, display: { xs: "none", sm: "block" } }}>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontWeight: 800,
                fontSize: 11.5,
                letterSpacing: 1.1,
                textTransform: "uppercase",
                color: "success.dark",
                lineHeight: 1,
              }}
            >
              {brand ? `SAPP II · ${brand.donor_name}` : "SAPP II"}
            </Typography>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontWeight: 700,
                fontSize: 15,
                color: "primary.dark",
                mt: 0.25,
                lineHeight: 1.1,
              }}
            >
              e-Voucher System
            </Typography>
          </Box>
          {/* The donor's own mark, beside the programme's: it is their
              money, and their name belongs on the page. */}
          {brand?.donor_logo_url && (
            <Box
              component="img"
              src={brand.donor_logo_url}
              alt={brand.donor_name}
              sx={{ height: 32, maxWidth: 72, objectFit: "contain", borderRadius: 0.5, display: "block" }}
            />
          )}
        </Stack>

        <Box sx={{ flex: 1 }} />

        <ActiveSeasonChip />
        {/* Where the bell was: it did nothing. The office is the thing that
            changes everything on screen, so it gets the spot. */}
        <OfficeSwitcher />
        <ColorModeSwitch />

        <Divider orientation="vertical" flexItem sx={{ mx: 0.5, my: 1.5 }} />

        {user && (
          <>
            <Box
              onClick={(e: MouseEvent<HTMLElement>) => setAnchor(e.currentTarget)}
              sx={{
                display: "flex",
                alignItems: "center",
                gap: 1,
                cursor: "pointer",
                borderRadius: 2,
                px: 1,
                py: 0.5,
                "&:hover": { bgcolor: "action.hover" },
              }}
            >
              <Avatar sx={{ width: 34, height: 34, bgcolor: "primary.main", fontSize: 14, fontWeight: 700 }}>
                {initials(user.name)}
              </Avatar>
              <Box sx={{ display: { xs: "none", md: "block" }, lineHeight: 1.15 }}>
                <Typography sx={{ fontWeight: 700, fontSize: 14 }}>{user.name}</Typography>
                <Typography sx={{ fontSize: 12, color: "text.secondary", textTransform: "capitalize" }}>
                  {user.role}
                </Typography>
              </Box>
            </Box>
            <Menu
              anchorEl={anchor}
              open={Boolean(anchor)}
              onClose={() => setAnchor(null)}
              anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
              transformOrigin={{ vertical: "top", horizontal: "right" }}
            >
              <MenuItem disabled sx={{ opacity: 1 }}>
                <Box>
                  <Typography sx={{ fontSize: 12, color: "text.secondary" }}>Signed in as</Typography>
                  <Typography sx={{ fontWeight: 700, fontSize: 14 }}>{user.email}</Typography>
                </Box>
              </MenuItem>
              <Divider />
              <MenuItem
                onClick={() => {
                  setAnchor(null);
                  navigate("/profile");
                }}
              >
                <ListItemIcon>
                  <PersonOutlineIcon fontSize="small" />
                </ListItemIcon>
                My profile
              </MenuItem>
              <MenuItem
                onClick={() => {
                  setAnchor(null);
                  void logout();
                }}
              >
                <ListItemIcon>
                  <LogoutIcon fontSize="small" />
                </ListItemIcon>
                Sign out
              </MenuItem>
            </Menu>
          </>
        )}
      </Toolbar>
    </AppBar>
  );
}
