import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";
import type { Role } from "../types/auth";

export type NavGroupId =
  | "overview"
  | "registration"
  | "vouchers"
  | "redemption"
  | "oversight"
  | "administration";

export interface NavGroupMeta {
  id: NavGroupId;
  label: string;
}

/** Ordered navigation groups (Filament-style). */
export const NAV_GROUPS: NavGroupMeta[] = [
  { id: "overview", label: "Overview" },
  { id: "registration", label: "Registration" },
  { id: "vouchers", label: "Vouchers" },
  { id: "redemption", label: "Redemption" },
  { id: "oversight", label: "Oversight" },
  { id: "administration", label: "Administration" },
];

/**
 * A resource = one entity's admin UI (List/Create/View/Edit), Filament-style.
 * The registry turns these into both routes and navigation.
 */
export interface ResourceConfig {
  name: string;
  routeBase: string;
  label: { singular: string; plural: string };
  icon: ComponentType<SvgIconProps>;
  navGroup: NavGroupId;
  navSort?: number;
  roles?: Role[];
  pages: {
    list: ComponentType;
    create?: ComponentType;
    view?: ComponentType;
    edit?: ComponentType;
  };
}
