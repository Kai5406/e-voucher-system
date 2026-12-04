import type { ResourceConfig } from "./types";
import {
  adminDistrictsResource,
  epasResource,
  gvhsResource,
  regionsResource,
  sectionsResource,
  tasResource,
  villagesResource,
} from "../features/admin-units";
import { dealersResource } from "../features/dealers/resource";
import { suppliersResource } from "../features/suppliers/resource";
import { farmersResource } from "../features/farmers/resource";
import { groupsResource } from "../features/groups/resource";
import {
  messageTemplatesResource,
  outboxResource,
  smsLogResource,
} from "../features/notifications/resource";
import { officeBrandingResource } from "../features/office-branding/resource";
import { packagesResource } from "../features/packages/resource";
import { permissionsResource } from "../features/permissions/resource";
import { redemptionsResource } from "../features/redemptions/resource";
import { rosterResource } from "../features/roster/resource";
import { seasonsResource } from "../features/seasons/resource";
import { usersResource } from "../features/users/resource";
import { voucherNumberingResource } from "../features/voucher-numbering/resource";
import { voucherSheetsResource } from "../features/voucher-sheets/resource";
import { vouchersResource } from "../features/vouchers/resource";

/** The single list of all resources — drives routes and navigation. */
export const resources: ResourceConfig[] = [
  groupsResource,
  farmersResource,
  // PMU's official list, next to the people being married up against it.
  rosterResource,
  seasonsResource,
  packagesResource,
  vouchersResource,
  // How a voucher number is made, and renumbering when that changes.
  voucherNumberingResource,
  // The printed sheet of those numbers - the paper backup for telling a
  // beneficiary their number, since an SMS gateway is not expected.
  voucherSheetsResource,
  suppliersResource,
  dealersResource,
  redemptionsResource,
  // Notifications — the outbox, the carrier's delivery log, and the wording.
  outboxResource,
  smsLogResource,
  messageTemplatesResource,
  usersResource,
  permissionsResource,
  // The office's own look: donor name, logo and colours.
  officeBrandingResource,
  // Admin units — Administration group, sorted after Users + Permissions
  // (navSort 20–26 keeps them at the bottom of the nav drawer).
  regionsResource,
  adminDistrictsResource,
  epasResource,
  tasResource,
  gvhsResource,
  villagesResource,
  sectionsResource,
];
