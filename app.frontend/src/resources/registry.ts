import type { ResourceConfig } from "./types";
import { usersResource } from "../features/users/resource";

/** The single list of all resources — drives routes and navigation. */
export const resources: ResourceConfig[] = [usersResource];
