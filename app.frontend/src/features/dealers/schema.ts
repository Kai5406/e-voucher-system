import { z } from "zod";

export interface DealerFormValues {
  shop_name: string;
  owner_name: string;
  district_id: string;
  epa_id: string;
  device_type: "SMARTPHONE" | "USSD";
  accreditation_status: "PENDING" | "ACCREDITED" | "REVOKED";
  user_id: string;
  /** The agro-dealers (companies) this point sells for. */
  supplier_ids: string[];
  /** Kept as text in the form so a half-typed "-13." does not fight the parser. */
  gps_lat: string;
  gps_lng: string;
}

const coordinate = (min: number, max: number, label: string) =>
  z
    .string()
    .trim()
    .refine((v) => v === "" || (!Number.isNaN(Number(v)) && Number(v) >= min && Number(v) <= max), {
      message: `${label} must be a number between ${min} and ${max}`,
    });

export function dealerSchema() {
  return z.object({
    shop_name: z.string().min(1, "Shop name is required").max(255),
    owner_name: z.string().min(1, "Owner name is required").max(255),
    district_id: z.string().min(1, "District is required"),
    epa_id: z.string().min(1, "EPA is required"),
    device_type: z.enum(["SMARTPHONE", "USSD"]),
    accreditation_status: z.enum(["PENDING", "ACCREDITED", "REVOKED"]),
    user_id: z.string(),
    supplier_ids: z.array(z.string()),
    gps_lat: coordinate(-90, 90, "Latitude"),
    gps_lng: coordinate(-180, 180, "Longitude"),
  })
    // Either both or neither: a latitude on its own is not a place.
    .refine((v) => (v.gps_lat === "") === (v.gps_lng === ""), {
      message: "Enter both latitude and longitude, or leave both empty",
      path: ["gps_lng"],
    });
}
