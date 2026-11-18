import { Box, Paper, Typography } from "@mui/material";
import { useAuth } from "../context/AuthContext";
import { navGroups } from "../resources/navigation";
import { isVisibleToUser } from "../lib/authz";
import NavGroup from "./NavGroup";
import { LAYOUT_GAP, SIDEBAR_GRADIENT, SIDEBAR_WIDTH, TOPBAR_HEIGHT } from "./constants";

export default function Sidebar() {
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

  return (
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
    </Box>
  );
}
