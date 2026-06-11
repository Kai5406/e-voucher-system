export type Gender = "M" | "F";
export type DisabilityStatus = "NONE" | "PHYSICAL" | "VISUAL" | "HEARING";
export type ValidationStatus = "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
export type AllocationStatus = "FULL" | "PARTIAL" | "NONE";
/** Optional group-level office tagged on a farmer. Only one farmer per group per role. */
export type OfficeRole = "CHAIRPERSON" | "SECRETARY" | "TREASURER";

export interface FarmerGroupRef {
  id: string;
  name: string;
  group_code: string;
  district?: {
    id: string;
    code: string;
    vote_code: string;
    name: string;
  } | null;
  village?: { id: string; code: string; name: string } | null;
  section?: { id: string; code: string; name: string } | null;
}

export interface FarmerRecord {
  id: string;
  farmer_code: string;
  group_id: string;
  group?: FarmerGroupRef;
  full_name: string;
  national_id: string;
  phone: string;
  gender: Gender;
  age: number;
  household_size: number;
  farm_size_ha: number | null;
  disability_status: DisabilityStatus;
  thumb_ref: string | null;
  biometric_ref: string | null;
  office_role: OfficeRole | null;
  gps_lat: number | null;
  gps_lng: number | null;
  validation_status: ValidationStatus;
  allocation_status?: AllocationStatus | null;
  validation_note: string | null;
  validated_by_id: string | null;
  registered_by_id: string | null;
  created_at: string;
  updated_at: string;
}
