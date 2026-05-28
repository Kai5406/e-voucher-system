import type { Role } from "../../types/auth";

export interface UserRecord {
  id: string;
  name: string;
  email: string;
  role: Role | null;
  roles: Role[];
  permissions?: string[];
}
