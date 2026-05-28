import { useState } from "react";
import {
  Box,
  Collapse,
  List,
  ListItemButton,
  ListItemIcon,
  ListItemText,
  Typography,
} from "@mui/material";
import ExpandMoreIcon from "@mui/icons-material/esm/ExpandMore";
import { useLocation, useNavigate } from "react-router-dom";
import type { NavGroupDef } from "../resources/navigation";

function isActive(pathname: string, path: string): boolean {
  return pathname === path || pathname.startsWith(`${path}/`);
}

export default function NavGroup({ group }: { group: NavGroupDef }) {
  const location = useLocation();
  const navigate = useNavigate();

  const containsActive = group.items.some((item) => isActive(location.pathname, item.path));
  const storageKey = `nav.group.${group.id}`;

  const [open, setOpen] = useState<boolean>(() => {
    const stored = localStorage.getItem(storageKey);
    return stored === null ? true : stored === "1";
  });

  // A group holding the active route stays open regardless of stored state.
  const effectiveOpen = open || containsActive;

  const toggle = () => {
    const next = !effectiveOpen;
    setOpen(next);
    localStorage.setItem(storageKey, next ? "1" : "0");
  };

  return (
    <Box sx={{ mb: 1 }}>
      <Box
        onClick={toggle}
        sx={{
          display: "flex",
          alignItems: "center",
          justifyContent: "space-between",
          px: 2,
          py: 0.75,
          cursor: "pointer",
          userSelect: "none",
        }}
      >
        <Typography
          sx={{
            fontFamily: '"Albert Sans", sans-serif',
            fontSize: 11,
            fontWeight: 700,
            letterSpacing: 1.2,
            textTransform: "uppercase",
            color: "rgba(255,255,255,0.55)",
          }}
        >
          {group.label}
        </Typography>
        <ExpandMoreIcon
          sx={{
            fontSize: 18,
            color: "rgba(255,255,255,0.55)",
            transform: effectiveOpen ? "rotate(0deg)" : "rotate(-90deg)",
            transition: "transform .2s ease",
          }}
        />
      </Box>

      <Collapse in={effectiveOpen} timeout="auto" unmountOnExit>
        <List dense disablePadding sx={{ px: 1 }}>
          {group.items.map((item) => {
            const active = isActive(location.pathname, item.path);
            const Icon = item.icon;
            return (
              <ListItemButton
                key={item.path}
                onClick={() => navigate(item.path)}
                selected={active}
                sx={{
                  mb: 0.5,
                  position: "relative",
                  color: "rgba(255,255,255,0.85)",
                  "& .MuiListItemIcon-root": { color: "inherit", minWidth: 36 },
                  "&:hover": { bgcolor: "rgba(255,255,255,0.08)" },
                  "&.Mui-selected, &.Mui-selected:hover": {
                    bgcolor: "rgba(255,255,255,0.16)",
                    color: "#fff",
                  },
                  // Straight maize left indicator — square, doesn't follow the radius.
                  "&.Mui-selected::before": {
                    content: '""',
                    position: "absolute",
                    left: 0,
                    top: "50%",
                    transform: "translateY(-50%)",
                    height: "60%",
                    width: "3px",
                    backgroundColor: "#f9a825",
                  },
                }}
              >
                <ListItemIcon>
                  <Icon fontSize="small" />
                </ListItemIcon>
                <ListItemText
                  primary={item.label}
                  primaryTypographyProps={{ fontSize: 14, fontWeight: active ? 700 : 500 }}
                />
              </ListItemButton>
            );
          })}
        </List>
      </Collapse>
    </Box>
  );
}
