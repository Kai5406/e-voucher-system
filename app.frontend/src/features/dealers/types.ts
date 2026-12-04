import type { DistrictRecord } from "../districts/types";
import type { SupplierRef } from "../suppliers/types";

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
  district: (DistrictRecord & { region?: { id: string; name: string } | null }) | null;
  epa_id: string | null;
  epa: DealerLocationRef | null;
  gps_lat: number | null;
  gps_lng: number | null;
  device_type: DeviceType;
  accreditation_status: AccreditationStatus;
  user_id: string | null;
  user?: { id: string; name: string; email: string };
  /** The agro-dealers (companies) this selling point sells for. */
  suppliers?: SupplierRef[];
  created_at: string;
  updated_at: string;
}
