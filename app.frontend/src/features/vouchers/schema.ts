import { z } from "zod";

export interface VoucherFormValues {
  farmer_id: string;
  package_id: string;
}

export function voucherSchema() {
  return z.object({
    farmer_id: z.string().min(1, "Farmer is required"),
    package_id: z.string().min(1, "Package is required"),
  });
}

export interface GroupVoucherFormValues {
  group_id: string;
  package_id: string;
}

export function groupVoucherSchema() {
  return z.object({
    group_id: z.string().min(1, "Group is required"),
    package_id: z.string().min(1, "Package is required"),
  });
}
