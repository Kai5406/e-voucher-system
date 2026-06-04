import { z } from "zod";

export interface DealerFormValues {
  shop_name: string;
  owner_name: string;
  district: string;
  epa: string;
  section: string;
  device_type: "SMARTPHONE" | "USSD";
  accreditation_status: "PENDING" | "ACCREDITED" | "REVOKED";
  user_id: string;
}

export function dealerSchema() {
  return z.object({
    shop_name: z.string().min(1, "Shop name is required").max(255),
    owner_name: z.string().min(1, "Owner name is required").max(255),
    district: z.string().min(1, "District is required").max(120),
    epa: z.string().min(1, "EPA is required").max(120),
    section: z.string().max(120),
    device_type: z.enum(["SMARTPHONE", "USSD"]),
    accreditation_status: z.enum(["PENDING", "ACCREDITED", "REVOKED"]),
    user_id: z.string(),
  });
}
