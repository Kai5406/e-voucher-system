import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";

/**
 * Dashboards are permission-gated like resources. List any permissions a user
 * needs to see this dashboard; admin (super-role) sees everything. The first
 * visible dashboard for a user is the one they land on by default — users can
 * switch via the picker, and their choice persists in localStorage.
 */
export interface DashboardConfig {
  id: string;
  label: string;
  description?: string;
  icon: ComponentType<SvgIconProps>;
  permissions?: string[];
  component: ComponentType;
}
