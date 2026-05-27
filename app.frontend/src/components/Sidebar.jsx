import React from "react";
import { Drawer, List, ListItemButton, ListItemIcon, ListItemText, Toolbar } from "@mui/material";
import DashboardIcon from "@mui/icons-material/Dashboard";
import GroupAddIcon from "@mui/icons-material/GroupAdd";
import PersonAddIcon from "@mui/icons-material/PersonAdd";
import ConfirmationNumberIcon from "@mui/icons-material/ConfirmationNumber";
import StoreIcon from "@mui/icons-material/Store";
import AssessmentIcon from "@mui/icons-material/Assessment";
import AdminPanelSettingsIcon from "@mui/icons-material/AdminPanelSettings";
import { useLocation, useNavigate } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";

const drawerWidth = 280;

export default function Sidebar() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const items = [
    { label: "Dashboard", icon: <DashboardIcon />, path: "/dashboard", roles: ["admin", "officer"] },
    { label: "Register Group", icon: <GroupAddIcon />, path: "/groups/register", roles: ["admin", "officer"] },
    { label: "Group Management", icon: <GroupAddIcon />, path: "/groups/manage", roles: ["admin", "officer"] },
    { label: "Register Farmer", icon: <PersonAddIcon />, path: "/farmers/register", roles: ["admin", "officer"] },
    { label: "Voucher Allocation", icon: <ConfirmationNumberIcon />, path: "/vouchers/allocate", roles: ["admin"] },
    { label: "Agro-dealer Portal", icon: <StoreIcon />, path: "/dealer", roles: ["dealer"] },
    { label: "Reports", icon: <AssessmentIcon />, path: "/reports", roles: ["admin", "officer"] },
    { label: "User Management", icon: <AdminPanelSettingsIcon />, path: "/users", roles: ["admin"] }
  ];

  const visible = items.filter((x) => user && x.roles.includes(user.role));

  return (
    <Drawer
      variant="permanent"
      sx={{
        width: drawerWidth,
        flexShrink: 0,
        "& .MuiDrawer-paper": { width: drawerWidth, boxSizing: "border-box" }
      }}
    >
      <Toolbar />
      <List>
        {visible.map((item) => (
          <ListItemButton
            key={item.path}
            selected={location.pathname === item.path}
            onClick={() => navigate(item.path)}
          >
            <ListItemIcon>{item.icon}</ListItemIcon>
            <ListItemText primary={item.label} />
          </ListItemButton>
        ))}
      </List>
    </Drawer>
  );
}
