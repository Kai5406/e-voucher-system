import { Box } from "@mui/material";
import { Outlet } from "react-router-dom";
import Topbar from "./Topbar";
import Sidebar from "./Sidebar";
import { LAYOUT_GAP, TOPBAR_HEIGHT } from "./constants";

export default function AppLayout() {
  return (
    <Box sx={{ minHeight: "100vh", bgcolor: "background.default" }}>
      <Topbar />
      <Box sx={{ display: "flex", pt: `${TOPBAR_HEIGHT}px`, alignItems: "flex-start" }}>
        <Sidebar />
        <Box component="main" sx={{ flex: 1, minWidth: 0, p: `${LAYOUT_GAP}px` }}>
          <Outlet />
        </Box>
      </Box>
    </Box>
  );
}
