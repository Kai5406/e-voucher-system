import { z } from "zod";

export interface GroupFormValues {
  name: string;
  type: "CLUB" | "COOP";
  district_id: string;
  epa: string;
  section: string;

  chairperson_name: string;
  chairperson_national_id: string;
  chairperson_phone: string;
  chairperson_biometric_ref: string;

  secretary_name: string;
  secretary_national_id: string;
  secretary_phone: string;
  secretary_biometric_ref: string;

  treasurer_name: string;
  treasurer_national_id: string;
  treasurer_phone: string;
  treasurer_biometric_ref: string;

  status: "ACTIVE" | "SUSPENDED";
}

export function groupSchema() {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    type: z.enum(["CLUB", "COOP"]),
    district_id: z.string().min(1, "District is required"),
    epa: z.string().min(1, "EPA is required").max(120),
    section: z.string().max(120),

    chairperson_name: z.string().min(1, "Chairperson name is required").max(255),
    chairperson_national_id: z.string().min(1, "National ID is required").max(64),
    chairperson_phone: z.string().min(1, "Phone is required").max(32),
    chairperson_biometric_ref: z.string().max(128),

    secretary_name: z.string().min(1, "Secretary name is required").max(255),
    secretary_national_id: z.string().min(1, "National ID is required").max(64),
    secretary_phone: z.string().min(1, "Phone is required").max(32),
    secretary_biometric_ref: z.string().max(128),

    treasurer_name: z.string().min(1, "Treasurer name is required").max(255),
    treasurer_national_id: z.string().min(1, "National ID is required").max(64),
    treasurer_phone: z.string().min(1, "Phone is required").max(32),
    treasurer_biometric_ref: z.string().max(128),

    status: z.enum(["ACTIVE", "SUSPENDED"]),
  });
}
