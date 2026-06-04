import { api } from "../../lib/api";
import type {
  DealerScorecardReport,
  DistrictReachReport,
  ValidationPipelineReport,
  VoucherFunnelReport,
} from "./types";

export async function getDistrictReach(): Promise<DistrictReachReport> {
  const { data } = await api.get<{ data: DistrictReachReport }>("/v1/reports/district-reach");
  return data.data;
}

export async function getVoucherFunnel(params?: {
  season_id?: string | null;
  package_type?: string | null;
}): Promise<VoucherFunnelReport> {
  const query: Record<string, string> = {};
  if (params?.season_id) query.season_id = params.season_id;
  if (params?.package_type) query.package_type = params.package_type;
  const { data } = await api.get<{ data: VoucherFunnelReport }>("/v1/reports/voucher-funnel", {
    params: query,
  });
  return data.data;
}

export async function getDealerScorecard(): Promise<DealerScorecardReport> {
  const { data } = await api.get<{ data: DealerScorecardReport }>("/v1/reports/dealer-scorecard");
  return data.data;
}

export async function getValidationPipeline(): Promise<ValidationPipelineReport> {
  const { data } = await api.get<{ data: ValidationPipelineReport }>(
    "/v1/reports/validation-pipeline",
  );
  return data.data;
}
