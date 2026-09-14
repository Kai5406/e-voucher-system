export interface DistrictReachRow {
  district: string;
  groups: number;
  farmers: number;
  issued: number;
  redeemed: number;
  redemption_rate: number;
}

export interface DistrictReachReport {
  totals: {
    districts: number;
    farmers: number;
    issued: number;
    redeemed: number;
    redemption_rate: number;
  };
  leading: DistrictReachRow | null;
  rows: DistrictReachRow[];
}

export interface FunnelStage {
  key: "registered" | "validated" | "issued" | "redeemed";
  label: string;
  count: number;
}

export interface FunnelPackageRow {
  package_type: string;
  issued: number;
  redeemed: number;
  redemption_rate: number;
}

export interface FunnelSeason {
  id: string;
  name: string;
  is_active: boolean;
}

export interface VoucherFunnelReport {
  stages: FunnelStage[];
  by_package_type: FunnelPackageRow[];
  filters: {
    seasons: FunnelSeason[];
    package_types: string[];
    selected: {
      season_id: string | null;
      package_type: string | null;
    };
  };
}

export interface DealerScorecardRow {
  id: string;
  shop_name: string;
  shop_code: string;
  district: string;
  accreditation_status: string;
  /** Inputs handed over — one per transaction. */
  redemptions: number;
  /** Distinct vouchers served. */
  vouchers: number;
  first_redemption: string | null;
  last_redemption: string | null;
}

export interface DealerScorecardReport {
  totals: { dealers: number; redemptions: number; vouchers: number };
  top: DealerScorecardRow | null;
  rows: DealerScorecardRow[];
}

export interface ValidationPipelineRow {
  district: string;
  pending: number;
  validated: number;
  rejected: number;
  deregistered: number;
  total: number;
}

export interface ValidationPipelineReport {
  totals: {
    pending: number;
    validated: number;
    rejected: number;
    deregistered: number;
    total: number;
  };
  rows: ValidationPipelineRow[];
}
