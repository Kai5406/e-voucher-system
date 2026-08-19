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
import { farmersResource } from "../features/farmers/resource";
import { groupsResource } from "../features/groups/resource";
import {
  messageTemplatesResource,
  outboxResource,
  smsLogResource,
} from "../features/notifications/resource";
import { packagesResource } from "../features/packages/resource";
import { permissionsResource } from "../features/permissions/resource";
import { redemptionsResource } from "../features/redemptions/resource";
import { seasonsResource } from "../features/seasons/resource";
import { usersResource } from "../features/users/resource";
import { vouchersResource } from "../features/vouchers/resource";

/** The single list of all resources — drives routes and navigation. */
export const resources: ResourceConfig[] = [
  groupsResource,
  farmersResource,
  seasonsResource,
  packagesResource,
  vouchersResource,
  dealersResource,
  redemptionsResource,
  // Notifications — the outbox, the carrier's delivery log, and the wording.
  outboxResource,
  smsLogResource,
  messageTemplatesResource,
  usersResource,
  permissionsResource,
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
