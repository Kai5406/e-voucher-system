export type Gender = "M" | "F";
export type DisabilityStatus = "NONE" | "PHYSICAL" | "VISUAL" | "HEARING";
export type ValidationStatus = "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
export type AllocationStatus = "FULL" | "PARTIAL" | "NONE";
import type { SmsLanguage } from "../notifications/types";

/** Optional group-level office tagged on a farmer. Only one farmer per group per role. */
export type OfficeRole = "CHAIRPERSON" | "SECRETARY" | "TREASURER";

export interface FarmerGroupRef {
  id: string;
  name: string;
  group_code: string;
  language?: SmsLanguage | null;
  language_label?: string | null;
  district?: {
    id: string;
    code: string;
    vote_code: string;
    name: string;
  } | null;
  epa?: { id: string; code: string; name: string } | null;
}

export interface FarmerLocationRef {
  id: string;
  code: string;
  name: string;
}

export interface FarmerRecord {
  id: string;
  farmer_code: string;
  group_id: string;
  group?: FarmerGroupRef;
  ta_id: string | null;
  traditional_authority: FarmerLocationRef | null;
  gvh_id: string | null;
  group_village_head: FarmerLocationRef | null;
  village_id: string | null;
  village: FarmerLocationRef | null;
  section_id: string | null;
  section: (FarmerLocationRef & { epa_name?: string | null }) | null;
  full_name: string;
  national_id: string;
  phone: string;
  /** The farmer's own choice; null means "as the group". */
  language: SmsLanguage | null;
  /** What they are actually texted in — own, else group's, else English. */
  sms_language: SmsLanguage;
  sms_language_label: string;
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
  /**
   * Whether a photograph is on file. Never the path and never the bytes: the
   * path would leak the server's storage layout, and the image has one route
   * of its own behind its own permission.
   */
  has_photo: boolean;
  /** Fingers on file, counted by the server on every list row. */
  fingerprint_count?: number;
  photo_captured_at: string | null;
  validation_status: ValidationStatus;
  allocation_status?: AllocationStatus | null;
  validation_note: string | null;
  validated_by_id: string | null;
  registered_by_id: string | null;
  created_at: string;
  updated_at: string;
}
