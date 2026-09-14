import { z } from "zod";
import type { GroupType } from "./types";
import type { SmsLanguage } from "../notifications/types";

export interface GroupFormValues {
  name: string;
  type: GroupType;
  language: SmsLanguage;
  district_id: string;
  epa_id: string;
  status: "ACTIVE" | "SUSPENDED";
}

export function groupSchema() {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    type: z.enum(["CLUB", "COOP", "ASSOCIATION"]),
    language: z.enum(["en", "ny", "tum"]),
    district_id: z.string().min(1, "District is required"),
    epa_id: z.string().min(1, "EPA is required"),
    status: z.enum(["ACTIVE", "SUSPENDED"]),
  });
}
