import { useEffect, useRef } from "react";
import { Box, Drawer, Paper, Typography } from "@mui/material";
import { useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { navGroups } from "../resources/navigation";
import { isVisibleToUser } from "../lib/authz";
import NavGroup from "./NavGroup";
import { LAYOUT_GAP, SIDEBAR_GRADIENT, SIDEBAR_WIDTH, TOPBAR_HEIGHT } from "./constants";

interface SidebarProps {
  /** Phones: the drawer is open. */
  mobileOpen?: boolean;
  onMobileClose?: () => void;
}

export default function Sidebar({ mobileOpen = false, onMobileClose }: SidebarProps) {
  const { can, user } = useAuth();
  const brand = user?.office?.brand;
  // Today's gradient for today's colour; an office with its own colour gets
  // the same gradient made from it.
  const ownColour = brand && brand.primary_color.toLowerCase() !== "#006eb6";

  const groups = navGroups
    .map((group) => ({
      ...group,
      items: group.items.filter((item) =>
        isVisibleToUser({ permissions: item.permissions }, can),
      ),
    }))
    .filter((group) => group.items.length > 0);

  // A tap on a menu item goes to the page, so the drawer closes after it.
  const { pathname } = useLocation();
  const closeRef = useRef(onMobileClose);
  closeRef.current = onMobileClose;
  useEffect(() => {
    closeRef.current?.();
  }, [pathname]);

  const panel = (
    <Paper
      elevation={0}
      sx={{
        height: "100%",
        borderRadius: 2,
        overflow: "hidden",
        display: "flex",
        flexDirection: "column",
        color: "#fff",
        background: ownColour
          ? (t) => `linear-gradient(165deg, ${t.palette.primary.dark} 0%, ${t.palette.primary.main} 70%, ${t.palette.primary.dark} 100%)`
          : SIDEBAR_GRADIENT,
        boxShadow: "0 12px 30px rgba(27,94,32,0.25)",
      }}
    >
      <Box
        sx={{
          flex: 1,
          overflowY: "auto",
          py: 2,
          "&::-webkit-scrollbar": { width: 6 },
          "&::-webkit-scrollbar-thumb": { bgcolor: "rgba(255,255,255,0.2)", borderRadius: 3 },
        }}
      >
        {groups.map((group) => (
          <NavGroup key={group.id} group={group} />
        ))}
      </Box>
      <Box sx={{ p: 2, borderTop: "1px solid rgba(255,255,255,0.12)" }}>
        <Typography sx={{ fontSize: 11, letterSpacing: 1, color: "rgba(255,255,255,0.6)" }}>
          {brand?.programme_line ?? "SAPP II · IFAD"}
        </Typography>
      </Box>
    </Paper>
  );

  return (
    <>
      <Box
        component="aside"
        sx={{
          width: SIDEBAR_WIDTH,
          flexShrink: 0,
          position: "sticky",
          alignSelf: "flex-start",
          top: TOPBAR_HEIGHT + LAYOUT_GAP,
          height: `calc(100vh - ${TOPBAR_HEIGHT + LAYOUT_GAP * 2}px)`,
          mt: `${LAYOUT_GAP}px`,
          ml: `${LAYOUT_GAP}px`,
          display: { xs: "none", md: "block" },
        }}
      >
        {panel}
      </Box>
      <Drawer
        open={mobileOpen}
        onClose={onMobileClose}
        ModalProps={{ keepMounted: true }}
        sx={{ display: { xs: "block", md: "none" } }}
        PaperProps={{
          // Starts under the topbar, which sits above the drawer layer.
          sx: {
            width: SIDEBAR_WIDTH + LAYOUT_GAP * 2,
            top: TOPBAR_HEIGHT,
            height: `calc(100% - ${TOPBAR_HEIGHT}px)`,
            bgcolor: "transparent",
            boxShadow: "none",
            p: `${LAYOUT_GAP}px`,
          },
        }}
      >
        {panel}
      </Drawer>
    </>
  );
}
