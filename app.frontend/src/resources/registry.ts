import type { ResourceConfig } from "./types";
import { dealersResource } from "../features/dealers/resource";
import { farmersResource } from "../features/farmers/resource";
import { groupsResource } from "../features/groups/resource";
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
  usersResource,
  permissionsResource,
];
