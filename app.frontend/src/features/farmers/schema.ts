import { z } from "zod";

export interface FarmerFormValues {
  group_id: string;
  full_name: string;
  national_id: string;
  phone: string;
  gender: "M" | "F";
  age: number;
  household_size: number;
  disability_status: "NONE" | "MILD" | "MODERATE" | "SEVERE";
  validation_status: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
}

export function farmerSchema() {
  return z.object({
    group_id: z.string().min(1, "Group is required"),
    full_name: z.string().min(1, "Full name is required").max(255),
    national_id: z.string().min(1, "National ID is required").max(64),
    phone: z.string().min(1, "Phone is required").max(32),
    gender: z.enum(["M", "F"]),
    age: z.number().int().min(0, "Age is required").max(120),
    household_size: z.number().int().min(1, "Household size is required").max(50),
    disability_status: z.enum(["NONE", "MILD", "MODERATE", "SEVERE"]),
    validation_status: z.enum(["PENDING", "VALIDATED", "REJECTED", "DEREGISTERED"]),
  });
}
