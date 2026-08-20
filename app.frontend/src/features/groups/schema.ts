import { z } from "zod";

export interface GroupFormValues {
  name: string;
  type: "CLUB" | "COOP";
  district_id: string;
  epa_id: string;
  status: "ACTIVE" | "SUSPENDED";
}

export function groupSchema() {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    type: z.enum(["CLUB", "COOP"]),
    district_id: z.string().min(1, "District is required"),
    epa_id: z.string().min(1, "EPA is required"),
    status: z.enum(["ACTIVE", "SUSPENDED"]),
  });
}
