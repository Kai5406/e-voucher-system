import { z } from "zod";

export interface DealerFormValues {
  shop_name: string;
  owner_name: string;
  district_id: string;
  village_id: string;
  /** Empty string means "no section selected" (village pivot was empty). */
  section_id: string;
  device_type: "SMARTPHONE" | "USSD";
  accreditation_status: "PENDING" | "ACCREDITED" | "REVOKED";
  user_id: string;
}

export function dealerSchema() {
  return z.object({
    shop_name: z.string().min(1, "Shop name is required").max(255),
    owner_name: z.string().min(1, "Owner name is required").max(255),
    district_id: z.string().min(1, "District is required"),
    village_id: z.string().min(1, "Village is required"),
    section_id: z.string(),
    device_type: z.enum(["SMARTPHONE", "USSD"]),
    accreditation_status: z.enum(["PENDING", "ACCREDITED", "REVOKED"]),
    user_id: z.string(),
  });
}
