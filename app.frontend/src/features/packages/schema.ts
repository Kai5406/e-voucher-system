import { z } from "zod";

export interface PackageItemValues {
  input_name: string;
  unit: string;
  quantity: number;
}

export interface PackageFormValues {
  season_id: string;
  name: string;
  type: "FERTILIZER" | "SEEDS" | "COMBO";
  is_active: boolean;
  /** Off: collected in one visit. On: any subset of what is outstanding, over several visits. */
  allows_partial_redemption: boolean;
  items: PackageItemValues[];
}

export function packageSchema() {
  return z.object({
    season_id: z.string().min(1, "Season is required"),
    name: z.string().min(1, "Name is required").max(120),
    type: z.enum(["FERTILIZER", "SEEDS", "COMBO"]),
    is_active: z.boolean(),
    allows_partial_redemption: z.boolean(),
    items: z
      .array(
        z.object({
          input_name: z.string().min(1, "Required").max(120),
          unit: z.string().min(1, "Required").max(20),
          quantity: z.number().min(0.01, "Min 0.01").max(100000),
        }),
      )
      .min(1, "Add at least one item"),
  });
}
