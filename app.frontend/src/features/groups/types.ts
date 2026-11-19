import type { DistrictRecord } from "../districts/types";
import type { SmsLanguage } from "../notifications/types";

export interface GroupLocationRef {
  id: string;
  code: string;
  name: string;
}

export type GroupType = "CLUB" | "COOP" | "ASSOCIATION";

/** Display names for the three shapes a Farmer Organisation takes. */
export const GROUP_TYPE_LABELS: Record<GroupType, string> = {
  CLUB: "Club",
  COOP: "Cooperative",
  ASSOCIATION: "Association",
};
export type GroupOfficeRole = "CHAIRPERSON" | "SECRETARY" | "TREASURER";
export type GroupStatus = "ACTIVE" | "SUSPENDED";

/** The order a group's constitution lists its offices in. */
export const OFFICE_ROLE_ORDER: GroupOfficeRole[] = ["CHAIRPERSON", "SECRETARY", "TREASURER"];

export const OFFICE_ROLE_LABEL: Record<GroupOfficeRole, string> = {
  CHAIRPERSON: "Chairperson",
  SECRETARY: "Secretary",
  TREASURER: "Treasurer",
};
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
  office_role: GroupOfficeRole | null;
  validation_status: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
  allocation_status: "FULL" | "PARTIAL" | "NONE";
}

/**
 * The member who holds one of the group's offices. Leadership lives on the
 * farmer, so a bearer is always a real roster member — the office itself is
 * the thing that can be empty, which is why the slot map holds nulls.
 */
export interface GroupOfficeBearer {
  farmer_id: string;
  farmer_code: string;
  name: string;
  national_id: string;
  phone: string;
  validation_status: GroupRosterMember["validation_status"];
}

export interface GroupRecord {
  id: string;
  group_code: string;
  name: string;
  type: GroupType;
  district_id: string | null;
  district: DistrictRecord | null;
  epa_id: string | null;
  epa: GroupLocationRef | null;
  office_bearers: Record<GroupOfficeRole, GroupOfficeBearer | null>;
  /** Offices with nobody in them yet. Empty once leadership is complete. */
  leadership_missing: GroupOfficeRole[];
  leadership_complete: boolean;
  gps_lat: number | null;
  gps_lng: number | null;
  status: GroupStatus;
  /** What members are texted in unless they have chosen their own. */
  language: SmsLanguage;
  language_label: string;
  /** Null: no member limit (PMU, November 2026: group size is open). */
  max_members: number | null;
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
