import { z } from "zod";
import type { GroupType } from "./types";
import type { SmsLanguage } from "../notifications/types";

export interface GroupFormValues {
  name: string;
  /** The FO code, e.g. BLK007. Blank on create: the server makes one. */
  group_code: string;
  type: GroupType;
  language: SmsLanguage;
  district_id: string;
  epa_id: string;
  status: "ACTIVE" | "SUSPENDED";
}

export function groupSchema() {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    group_code: z
      .string()
      .transform((value) => value.trim().toUpperCase())
      .refine((value) => value === "" || /^[A-Z0-9][A-Z0-9-]{1,19}$/.test(value), {
        message: "Use capital letters, digits and dashes only, e.g. BLK007.",
      }),
    type: z.enum(["CLUB", "COOP", "ASSOCIATION"]),
    language: z.enum(["en", "ny", "tum"]),
    district_id: z.string().min(1, "District is required"),
    epa_id: z.string().min(1, "EPA is required"),
    status: z.enum(["ACTIVE", "SUSPENDED"]),
  });
}
