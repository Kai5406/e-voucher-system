export type GroupType = "CLUB" | "COOP";
export type GroupStatus = "ACTIVE" | "SUSPENDED";

export interface GroupRosterMember {
  id: string;
  farmer_code: string;
  full_name: string;
  national_id: string;
  phone: string;
  validation_status: "PENDING" | "VALIDATED" | "REJECTED" | "DEREGISTERED";
}

export interface GroupRecord {
  id: string;
  group_code: string;
  name: string;
  type: GroupType;
  district: string;
  epa: string;
  section: string | null;
  leader_name: string;
  leader_national_id: string;
  leader_phone: string;
  leader_thumb_ref: string | null;
  gps_lat: number | null;
  gps_lng: number | null;
  status: GroupStatus;
  max_members: number;
  registered_by_id: string | null;
  farmers_count?: number;
  farmers?: GroupRosterMember[];
  created_at: string;
  updated_at: string;
}
