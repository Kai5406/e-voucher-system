import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";
import { NAV_GROUPS, type NavGroupId } from "./types";
import { resources } from "./registry";
import DashboardIcon from "@mui/icons-material/esm/Dashboard";
import StoreIcon from "@mui/icons-material/esm/Store";
import AssessmentIcon from "@mui/icons-material/esm/Assessment";
import HistoryIcon from "@mui/icons-material/esm/History";
import CompareArrowsIcon from "@mui/icons-material/esm/CompareArrows";
import FingerprintIcon from "@mui/icons-material/esm/Fingerprint";

export interface NavItemDef {
  label: string;
  path: string;
  icon: ComponentType<SvgIconProps>;
  permissions?: string[];
}

export interface NavGroupDef {
  id: string;
  label: string;
  items: NavItemDef[];
}

interface InternalItem extends NavItemDef {
  navGroup: NavGroupId;
  sort: number;
}

/** Standalone links: Dashboard + modules not yet migrated to the resource pattern. */
const staticItems: InternalItem[] = [
  { navGroup: "overview", sort: 0, label: "Dashboard", path: "/dashboard", icon: DashboardIcon, permissions: ["dashboards.view"] },
  { navGroup: "registration", sort: 50, label: "Fingerprint desk", path: "/fingerprint-desk", icon: FingerprintIcon, permissions: ["farmers.enrol_biometrics"] },
  { navGroup: "registration", sort: 51, label: "Remote scanner", path: "/remote-scanner", icon: FingerprintIcon, permissions: ["farmers.enrol_biometrics"] },
  { navGroup: "registration", sort: 52, label: "Matching", path: "/matching", icon: CompareArrowsIcon, permissions: ["roster.view"] },
  { navGroup: "redemption", sort: 1, label: "Redemption Portal", path: "/dealer", icon: StoreIcon, permissions: ["redemptions.create"] },
  { navGroup: "redemption", sort: 3, label: "Counter fingerprint desk", path: "/counter-desk", icon: FingerprintIcon, permissions: ["redemptions.create"] },
  { navGroup: "redemption", sort: 2, label: "Identity check", path: "/identity-check", icon: FingerprintIcon, permissions: ["farmers.verify_identity"] },
  { navGroup: "oversight", sort: 0, label: "Reports", path: "/reports", icon: AssessmentIcon, permissions: ["reports.view"] },
  { navGroup: "oversight", sort: 1, label: "Audit log", path: "/audit", icon: HistoryIcon, permissions: ["audit.view"] },
];

/** Resource-derived links: each resource contributes a nav item to its group. */
const resourceItems: InternalItem[] = resources.map((resource, index) => ({
  navGroup: resource.navGroup,
  sort: resource.navSort ?? 100 + index,
  label: resource.label.plural,
  path: `/${resource.routeBase}`,
  icon: resource.icon,
  permissions: resource.permissions,
}));

const allItems: InternalItem[] = [...staticItems, ...resourceItems];

export const navGroups: NavGroupDef[] = NAV_GROUPS.map((group) => ({
  id: group.id,
  label: group.label,
  items: allItems
    .filter((item) => item.navGroup === group.id)
    .sort((a, b) => a.sort - b.sort)
    .map(({ label, path, icon, permissions }) => ({ label, path, icon, permissions })),
})).filter((group) => group.items.length > 0);
