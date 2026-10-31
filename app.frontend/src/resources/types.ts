import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";

export type NavGroupId =
  | "overview"
  | "registration"
  | "vouchers"
  | "redemption"
  | "notifications"
  | "oversight"
  | "administration"
  | "identity-access-management";

export interface NavGroupMeta {
  id: NavGroupId;
  label: string;
}

/** Ordered navigation groups (Filament-style). */
export const NAV_GROUPS: NavGroupMeta[] = [
  { id: "overview", label: "Overview" },
  { id: "registration", label: "Verification" },
  { id: "vouchers", label: "Vouchers" },
  { id: "redemption", label: "Redemption" },
  { id: "notifications", label: "Notifications" },
  { id: "oversight", label: "Oversight" },
  { id: "administration", label: "Administration" },
  { id: "identity-access-management", label: "Identity & Access Management" },
];

/**
 * A resource = one entity's admin UI (List/Create/View/Edit), Filament-style.
 * The registry turns these into both routes and navigation.
 *
 * Visibility is permission-based — list one or more permission names; a user
 * holding ANY of them sees the resource. Admin (super-role) sees everything.
 */
export interface ResourceConfig {
  name: string;
  routeBase: string;
  label: { singular: string; plural: string };
  icon: ComponentType<SvgIconProps>;
  navGroup: NavGroupId;
  navSort?: number;
  permissions?: string[];
  pages: {
    list: ComponentType;
    create?: ComponentType;
    view?: ComponentType;
    edit?: ComponentType;
  };
}
