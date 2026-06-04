import { z } from "zod";

export interface SeasonFormValues {
  name: string;
  year: number;
  starts_at: string;
  ends_at: string;
  is_active: boolean;
}

export function seasonSchema() {
  return z.object({
    name: z.string().min(1, "Name is required").max(64),
    year: z.number().int().min(2020).max(2100),
    starts_at: z.string(),
    ends_at: z.string(),
    is_active: z.boolean(),
  });
}
