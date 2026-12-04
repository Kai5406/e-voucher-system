import { useState } from "react";
import { Box } from "@mui/material";
import { Outlet } from "react-router-dom";
import Topbar from "./Topbar";
import Sidebar from "./Sidebar";
import { RouteErrorBoundary } from "../components/ErrorBoundary";
import { LAYOUT_GAP, TOPBAR_HEIGHT } from "./constants";

export default function AppLayout() {
  // The menu on a phone: a drawer the topbar button opens.
  const [menuOpen, setMenuOpen] = useState(false);

  return (
    <Box sx={{ minHeight: "100vh", bgcolor: "background.default" }}>
      <Topbar onMenuClick={() => setMenuOpen(true)} />
      <Box sx={{ display: "flex", pt: `${TOPBAR_HEIGHT}px`, alignItems: "flex-start" }}>
        <Sidebar mobileOpen={menuOpen} onMobileClose={() => setMenuOpen(false)} />
        <Box component="main" sx={{ flex: 1, minWidth: 0, p: `${LAYOUT_GAP}px` }}>
          {/* Page-scoped: a crash inside one resource keeps the topbar and
              sidebar alive, so the user can simply click somewhere else. */}
          <RouteErrorBoundary>
            <Outlet />
          </RouteErrorBoundary>
        </Box>
      </Box>
    </Box>
  );
}
