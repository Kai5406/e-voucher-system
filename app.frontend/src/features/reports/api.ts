import { api } from "../../lib/api";
import { downloadFile, todayStamp } from "../../lib/download";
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

// ── PDF exports (brand-styled, summary-only) ─────────────────────────────

export async function exportDistrictReachPdf(): Promise<void> {
  await downloadFile("/v1/reports/district-reach/pdf", `district-reach-${todayStamp()}.pdf`);
}

export async function exportVoucherFunnelPdf(params?: {
  season_id?: string | null;
  package_type?: string | null;
}): Promise<void> {
  await downloadFile("/v1/reports/voucher-funnel/pdf", `voucher-funnel-${todayStamp()}.pdf`, {
    season_id: params?.season_id ?? undefined,
    package_type: params?.package_type ?? undefined,
  });
}

export async function exportDealerScorecardPdf(): Promise<void> {
  await downloadFile("/v1/reports/dealer-scorecard/pdf", `dealer-scorecard-${todayStamp()}.pdf`);
}

export async function exportValidationPipelinePdf(): Promise<void> {
  await downloadFile(
    "/v1/reports/validation-pipeline/pdf",
    `validation-pipeline-${todayStamp()}.pdf`,
  );
}
