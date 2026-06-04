import { z } from "zod";

export interface GroupFormValues {
  name: string;
  type: "CLUB" | "COOP";
  district: string;
  epa: string;
  section: string;
  leader_name: string;
  leader_national_id: string;
  leader_phone: string;
  status: "ACTIVE" | "SUSPENDED";
}

export function groupSchema() {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    type: z.enum(["CLUB", "COOP"]),
    district: z.string().min(1, "District is required").max(120),
    epa: z.string().min(1, "EPA is required").max(120),
    section: z.string().max(120),
    leader_name: z.string().min(1, "Leader name is required").max(255),
    leader_national_id: z.string().min(1, "National ID is required").max(64),
    leader_phone: z.string().min(1, "Phone is required").max(32),
    status: z.enum(["ACTIVE", "SUSPENDED"]),
  });
}
