import { useState } from "react";
import type { MouseEvent } from "react";
import {
  AppBar,
  Avatar,
  Badge,
  Box,
  Chip,
  Divider,
  IconButton,
  ListItemIcon,
  Menu,
  MenuItem,
  Toolbar,
  Tooltip,
  Typography,
} from "@mui/material";
import AgricultureRoundedIcon from "@mui/icons-material/esm/AgricultureRounded";
import NotificationsNoneIcon from "@mui/icons-material/esm/NotificationsNone";
import LogoutIcon from "@mui/icons-material/esm/Logout";
import PersonOutlineIcon from "@mui/icons-material/esm/PersonOutline";
import { useNavigate } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { TOPBAR_HEIGHT } from "./constants";

function initials(name: string): string {
  return name
    .split(" ")
    .map((part) => part[0])
    .filter(Boolean)
    .slice(0, 2)
    .join("")
    .toUpperCase();
}

export default function Topbar() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);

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
        <Box
          sx={{
            width: 36,
            height: 36,
            borderRadius: 1.5,
            display: "grid",
            placeItems: "center",
            color: "#fff",
            background: "linear-gradient(160deg,#004f88,#006eb6)",
          }}
        >
          <AgricultureRoundedIcon fontSize="small" />
        </Box>
        <Typography variant="h6" sx={{ fontWeight: 800, letterSpacing: 0.2 }}>
          e-Voucher{" "}
          <Box component="span" sx={{ color: "primary.main" }}>
            System
          </Box>
        </Typography>

        <Box sx={{ flex: 1 }} />

        <Chip
          label="2025/26 Season"
          variant="outlined"
          size="small"
          sx={{ fontWeight: 700, display: { xs: "none", sm: "inline-flex" } }}
        />
        <Tooltip title="Notifications">
          <IconButton>
            <Badge color="secondary" variant="dot">
              <NotificationsNoneIcon />
            </Badge>
          </IconButton>
        </Tooltip>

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
