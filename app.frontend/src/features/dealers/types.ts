import type { DistrictRecord } from "../districts/types";

export type DeviceType = "SMARTPHONE" | "USSD";
export type AccreditationStatus = "PENDING" | "ACCREDITED" | "REVOKED";

export interface DealerLocationRef {
  id: string;
  code: string;
  name: string;
}

export interface AgroDealerRecord {
  id: string;
  shop_code: string;
  shop_name: string;
  owner_name: string;
  district_id: string | null;
  district: DistrictRecord | null;
  village_id: string | null;
  village: DealerLocationRef | null;
  section_id: string | null;
  section: DealerLocationRef | null;
  gps_lat: number | null;
  gps_lng: number | null;
  device_type: DeviceType;
  accreditation_status: AccreditationStatus;
  user_id: string | null;
  user?: { id: string; name: string; email: string };
  created_at: string;
  updated_at: string;
}
