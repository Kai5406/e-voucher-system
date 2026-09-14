import { z } from "zod";

export interface FarmerFormValues {
  group_id: string;
  /** Customary chain (TA → GVH → Village). All optional; UI flags gaps. */
  ta_id: string;
  gvh_id: string;
  village_id: string;
  /** Agricultural-extension leaf. Optional — ~85% of villages have no pivot row. */
  section_id: string;
  full_name: string;
  national_id: string;
  phone: string;
  /** "" = as the group. */
  language: "" | "en" | "ny" | "tum";
  gender: "M" | "F";
  age: number;
  household_size: number;
  farm_size_ha: number | null;
  disability_status: "NONE" | "PHYSICAL" | "VISUAL" | "HEARING";
  biometric_ref: string;
  /** Empty string means "no office"; backend treats as null. */
  office_role: "" | "CHAIRPERSON" | "SECRETARY" | "TREASURER";
  validation_status: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
}

export function farmerSchema() {
  return z.object({
    group_id: z.string().min(1, "Group is required"),
    ta_id: z.string(),
    gvh_id: z.string(),
    village_id: z.string(),
    section_id: z.string(),
    full_name: z.string().min(1, "Full name is required").max(255),
    national_id: z
      .string()
      .trim()
      .toUpperCase()
      // The NRB card: exactly eight letters or digits. The server enforces the
      // same rule (App\Rules\NationalId); catching it here saves a round trip.
      .regex(/^[A-Z0-9]{8}$/, "National ID must be exactly 8 letters or numbers"),
    phone: z.string().min(1, "Phone is required").max(32),
    language: z.enum(["", "en", "ny", "tum"]),
    gender: z.enum(["M", "F"]),
    age: z.number().int().min(0, "Age is required").max(120),
    household_size: z.number().int().min(1, "Household size is required").max(50),
    farm_size_ha: z
      .union([z.number().nonnegative().max(10000), z.null()])
      .optional()
      .default(null),
    disability_status: z.enum(["NONE", "PHYSICAL", "VISUAL", "HEARING"]),
    biometric_ref: z.string().max(128),
    office_role: z.enum(["", "CHAIRPERSON", "SECRETARY", "TREASURER"]),
    validation_status: z.enum(["PENDING", "VALIDATED", "REJECTED", "DEREGISTERED"]),
  });
}
