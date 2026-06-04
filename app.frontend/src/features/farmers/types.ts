export type Gender = "M" | "F";
export type DisabilityStatus = "NONE" | "MILD" | "MODERATE" | "SEVERE";
export type ValidationStatus = "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
export type AllocationStatus = "FULL" | "PARTIAL" | "NONE";

export interface FarmerGroupRef {
  id: string;
  name: string;
  group_code: string;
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
