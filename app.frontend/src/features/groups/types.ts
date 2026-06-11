import type { DistrictRecord } from "../districts/types";

export interface GroupLocationRef {
  id: string;
  code: string;
  name: string;
}

export type GroupType = "CLUB" | "COOP";
export type GroupStatus = "ACTIVE" | "SUSPENDED";
export type GroupValidationStatus = "PENDING" | "VALIDATED";

export interface GroupRosterMember {
  id: string;
  farmer_code: string;
  full_name: string;
  national_id: string;
  phone: string;
  gender: "M" | "F";
  age: number;
  household_size: number;
  farm_size_ha: number | null;
  disability_status: "NONE" | "PHYSICAL" | "VISUAL" | "HEARING";
  biometric_ref: string | null;
  /** Member-level designation as a group office-bearer. */
  office_role: "CHAIRPERSON" | "SECRETARY" | "TREASURER" | null;
  validation_status: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
  allocation_status: "FULL" | "PARTIAL" | "NONE";
}

/**
 * Group office-bearer (chairperson / secretary / treasurer). All four fields
 * land on the wire as `<role>_<field>` columns; the resource layer rolls
 * them back into this object for ergonomic UI access.
 */
export interface GroupOfficeBearer {
  name: string | null;
  national_id: string | null;
  phone: string | null;
  biometric_ref: string | null;
}

export interface GroupRecord {
  id: string;
  group_code: string;
  name: string;
  type: GroupType;
  district_id: string | null;
  district: DistrictRecord | null;
  village_id: string | null;
  village: GroupLocationRef | null;
  section_id: string | null;
  section: GroupLocationRef | null;
  chairperson: GroupOfficeBearer;
  secretary: GroupOfficeBearer;
  treasurer: GroupOfficeBearer;
  gps_lat: number | null;
  gps_lng: number | null;
  status: GroupStatus;
  max_members: number;
  validation_status: GroupValidationStatus;
  validated_at: string | null;
  validated_by_id: string | null;
  validation_note: string | null;
  registered_by_id: string | null;
  farmers_count?: number;
  /** Total redeemed vouchers (any season) across this group's farmers. */
  redeemed_vouchers_count?: number;
  farmers?: GroupRosterMember[];
  created_at: string;
  updated_at: string;
}
