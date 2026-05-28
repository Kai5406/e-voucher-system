import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";
import type { Role } from "../types/auth";
import { NAV_GROUPS, type NavGroupId } from "./types";
import { resources } from "./registry";
import DashboardIcon from "@mui/icons-material/esm/Dashboard";
import GroupAddIcon from "@mui/icons-material/esm/GroupAdd";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import PersonAddIcon from "@mui/icons-material/esm/PersonAdd";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import StoreIcon from "@mui/icons-material/esm/Store";
import AssessmentIcon from "@mui/icons-material/esm/Assessment";

export interface NavItemDef {
  label: string;
  path: string;
  icon: ComponentType<SvgIconProps>;
  roles?: Role[];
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
  { navGroup: "overview", sort: 0, label: "Dashboard", path: "/dashboard", icon: DashboardIcon, roles: ["admin", "officer"] },
  { navGroup: "registration", sort: 0, label: "Register Group", path: "/groups/register", icon: GroupAddIcon, roles: ["admin", "officer"] },
  { navGroup: "registration", sort: 1, label: "Groups", path: "/groups/manage", icon: GroupsIcon, roles: ["admin", "officer"] },
  { navGroup: "registration", sort: 2, label: "Register Farmer", path: "/farmers/register", icon: PersonAddIcon, roles: ["admin", "officer"] },
  { navGroup: "vouchers", sort: 0, label: "Voucher Allocation", path: "/vouchers/allocate", icon: ConfirmationNumberIcon, roles: ["admin"] },
  { navGroup: "redemption", sort: 0, label: "Agro-dealer Portal", path: "/dealer", icon: StoreIcon, roles: ["dealer"] },
  { navGroup: "oversight", sort: 0, label: "Reports", path: "/reports", icon: AssessmentIcon, roles: ["admin", "officer"] },
];

/** Resource-derived links: each resource contributes a nav item to its group. */
const resourceItems: InternalItem[] = resources.map((resource, index) => ({
  navGroup: resource.navGroup,
  sort: resource.navSort ?? 100 + index,
  label: resource.label.plural,
  path: `/${resource.routeBase}`,
  icon: resource.icon,
  roles: resource.roles,
}));

const allItems: InternalItem[] = [...staticItems, ...resourceItems];

export const navGroups: NavGroupDef[] = NAV_GROUPS.map((group) => ({
  id: group.id,
  label: group.label,
  items: allItems
    .filter((item) => item.navGroup === group.id)
    .sort((a, b) => a.sort - b.sort)
    .map(({ label, path, icon, roles }) => ({ label, path, icon, roles })),
})).filter((group) => group.items.length > 0);
