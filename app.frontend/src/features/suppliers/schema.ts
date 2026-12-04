import { z } from "zod";

export interface SupplierFormValues {
  code: string;
  name: string;
  is_active: boolean;
  selling_point_ids: string[];
}

export function supplierSchema() {
  return z.object({
    code: z
      .string()
      .trim()
      .min(1, "Code is required")
      .max(32)
      .regex(/^[A-Za-z0-9][A-Za-z0-9_-]*$/, "Use letters, numbers, - or _ only (for example SFFRFM)"),
    name: z.string().trim().min(1, "Name is required").max(255),
    is_active: z.boolean(),
    selling_point_ids: z.array(z.string()),
  });
}
