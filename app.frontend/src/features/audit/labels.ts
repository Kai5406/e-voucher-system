/**
 * Shared display labels for audit actions. Used by both the in-line activity
 * feed (per-subject) and the comprehensive audit log table.
 */

export const ACTION_LABEL: Record<string, string> = {
  // Auth
  "auth.login_succeeded": "Signed in",
  "auth.login_failed": "Sign-in failed",
  "auth.logout": "Signed out",
  "auth.profile_updated": "Profile updated",
  "auth.password_changed": "Password changed",
  "auth.password_change_failed": "Password change failed",
  // Farmer
  "farmer.registered": "Farmer registered",
  "farmer.updated": "Farmer details updated",
  "farmer.deleted": "Farmer deleted",
  "farmer.validation_changed": "Validation status changed",
  // Group
  "group.created": "Group created",
  "group.updated": "Group updated",
  "group.validated": "Group validated",
  "group.deleted": "Group deleted",
  // Voucher
  "voucher.allocated": "Voucher allocated",
  "voucher.cancelled": "Voucher cancelled",
  "voucher.deleted": "Voucher deleted",
  // Role / permissions
  "role.created": "Role created",
  "role.renamed": "Role renamed",
  "role.deleted": "Role deleted",
  "role.module_level_set": "Module access changed",
  "role.permission_toggled": "Permission toggled",
  // User
  "user.created": "User created",
  "user.updated": "User updated",
  "user.roles_changed": "User roles changed",
  "user.deleted": "User deleted",
  // Dealer
  "dealer.created": "Dealer created",
  "dealer.updated": "Dealer updated",
  "dealer.deleted": "Dealer deleted",
  // Package / Season
  "package.created": "Package created",
  "package.updated": "Package updated",
  "package.deleted": "Package deleted",
  "season.created": "Season created",
  "season.updated": "Season updated",
  "season.deleted": "Season deleted",
  // Admin units
  "admin_unit.region_created": "Region created",
  "admin_unit.region_updated": "Region updated",
  "admin_unit.region_deleted": "Region deleted",
  "admin_unit.district_created": "District created",
  "admin_unit.district_updated": "District updated",
  "admin_unit.district_deleted": "District deleted",
  "admin_unit.epa_created": "EPA created",
  "admin_unit.epa_updated": "EPA updated",
  "admin_unit.epa_deleted": "EPA deleted",
  "admin_unit.ta_created": "TA created",
  "admin_unit.ta_updated": "TA updated",
  "admin_unit.ta_deleted": "TA deleted",
  "admin_unit.gvh_created": "GVH created",
  "admin_unit.gvh_updated": "GVH updated",
  "admin_unit.gvh_deleted": "GVH deleted",
  "admin_unit.village_created": "Village created",
  "admin_unit.village_updated": "Village updated",
  "admin_unit.village_deleted": "Village deleted",
  "admin_unit.section_created": "Section created",
  "admin_unit.section_updated": "Section updated",
  "admin_unit.section_deleted": "Section deleted",
  // Exports
  "export.farmers": "Farmers CSV exported",
  "export.groups": "Groups CSV exported",
  "export.vouchers": "Vouchers CSV exported",
  "export.dealers": "Dealers CSV exported",
  "export.redemptions": "Redemptions CSV exported",
  "export.audit": "Audit trail CSV exported",
  // Approve / Reject / Print — pre-registered so future backend writes
  // render cleanly (the stakeholder action list calls these out explicitly,
  // even where the workflow doesn't emit them yet).
  "voucher.approved": "Voucher approved",
  "voucher.rejected": "Voucher rejected",
  "voucher.printed": "Voucher printed",
  "farmer.approved": "Farmer approved",
  "farmer.rejected": "Farmer rejected",
  "group.approved": "Group approved",
  "group.rejected": "Group rejected",
  "report.printed": "Report printed",
};

export const ACTION_TONE: Record<string, "default" | "primary" | "success" | "warning" | "error"> = {
  "auth.login_succeeded": "success",
  "auth.login_failed": "error",
  "auth.password_change_failed": "error",
  "farmer.registered": "success",
  "farmer.deleted": "error",
  "farmer.validation_changed": "primary",
  "group.created": "success",
  "group.validated": "success",
  "group.deleted": "error",
  "voucher.allocated": "success",
  "voucher.cancelled": "warning",
  "voucher.deleted": "error",
  "role.created": "success",
  "role.deleted": "error",
  "role.renamed": "primary",
  "role.module_level_set": "primary",
  "role.permission_toggled": "primary",
  "user.created": "success",
  "user.deleted": "error",
  "user.roles_changed": "primary",
  "dealer.created": "success",
  "dealer.deleted": "error",
  "package.created": "success",
  "package.deleted": "error",
  "season.created": "success",
  "season.deleted": "error",
  "voucher.approved": "success",
  "voucher.rejected": "error",
  "voucher.printed": "primary",
  "farmer.approved": "success",
  "farmer.rejected": "error",
  "group.approved": "success",
  "group.rejected": "error",
  "report.printed": "primary",
};

/**
 * Human label for a role slug. The audit log displays the role next to the
 * actor name on every row; raw slugs ("super_admin") read like leaked
 * internals. Centralised so the table cell and the drawer agree.
 */
export const ROLE_LABEL: Record<string, string> = {
  admin: "Admin",
  super_admin: "Super admin",
  officer: "Officer",
  dealer: "Dealer",
  mne: "M&E",
};

/**
 * Background / foreground / border colour triple per role. Treat admin
 * roles as elevated-privilege (warning amber), oversight roles (M&E) as
 * primary blue, operational roles (officer/dealer) as neutral.
 */
export const ROLE_TONE: Record<string, { bg: string; fg: string; border: string }> = {
  admin: { bg: "rgba(245,124,0,0.10)", fg: "#b45309", border: "rgba(245,124,0,0.30)" },
  super_admin: { bg: "rgba(245,124,0,0.10)", fg: "#b45309", border: "rgba(245,124,0,0.30)" },
  officer: { bg: "rgba(0,110,182,0.10)", fg: "#004f88", border: "rgba(0,110,182,0.25)" },
  mne: { bg: "rgba(0,110,182,0.10)", fg: "#004f88", border: "rgba(0,110,182,0.25)" },
  dealer: { bg: "rgba(46,125,50,0.10)", fg: "#2e7d32", border: "rgba(46,125,50,0.25)" },
};

export function roleLabel(slug: string | null): string {
  if (!slug) return "";
  return ROLE_LABEL[slug] ?? slug.replace(/_/g, " ").replace(/\b\w/g, (c) => c.toUpperCase());
}

export const MODULE_LABEL: Record<string, string> = {
  auth: "Auth",
  users: "Users",
  roles: "Roles",
  farmers: "Farmers",
  groups: "Groups",
  vouchers: "Vouchers",
  dealers: "Dealers",
  redemptions: "Redemptions",
  packages: "Packages",
  seasons: "Seasons",
  admin_units: "Admin units",
  exports: "Exports",
};

export const MODULE_TONE: Record<string, { bg: string; fg: string; border: string }> = {
  auth: { bg: "rgba(28,43,31,0.06)", fg: "#37474f", border: "rgba(28,43,31,0.15)" },
  users: { bg: "rgba(0,110,182,0.08)", fg: "#004f88", border: "rgba(0,110,182,0.20)" },
  roles: { bg: "rgba(0,110,182,0.08)", fg: "#004f88", border: "rgba(0,110,182,0.20)" },
  farmers: { bg: "rgba(46,125,50,0.08)", fg: "#2e7d32", border: "rgba(46,125,50,0.20)" },
  groups: { bg: "rgba(46,125,50,0.08)", fg: "#2e7d32", border: "rgba(46,125,50,0.20)" },
  vouchers: { bg: "rgba(245,124,0,0.08)", fg: "#e65100", border: "rgba(245,124,0,0.25)" },
  dealers: { bg: "rgba(245,124,0,0.08)", fg: "#e65100", border: "rgba(245,124,0,0.25)" },
  redemptions: { bg: "rgba(245,124,0,0.08)", fg: "#e65100", border: "rgba(245,124,0,0.25)" },
  packages: { bg: "rgba(123,31,162,0.08)", fg: "#6a1b9a", border: "rgba(123,31,162,0.20)" },
  seasons: { bg: "rgba(123,31,162,0.08)", fg: "#6a1b9a", border: "rgba(123,31,162,0.20)" },
  admin_units: { bg: "rgba(94,53,177,0.08)", fg: "#4527a0", border: "rgba(94,53,177,0.20)" },
  exports: { bg: "rgba(28,43,31,0.06)", fg: "#37474f", border: "rgba(28,43,31,0.15)" },
};

export function actionLabel(action: string): string {
  return ACTION_LABEL[action] ?? action;
}

export function moduleLabel(module: string | null): string {
  if (!module) return "—";
  return MODULE_LABEL[module] ?? module;
}
