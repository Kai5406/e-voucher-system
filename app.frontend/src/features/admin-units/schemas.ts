import { z } from "zod";

const codeField = z
  .string()
  .min(1, "Code is required")
  .max(32, "Maximum 32 characters")
  .regex(/^[A-Za-z0-9_\-./]+$/, "Only letters, digits, dashes, underscores, slashes and dots are allowed");

const nameField = z.string().min(1, "Name is required").max(120);

const uuidField = z.string().uuid("Select a valid option");

// ── Regions ────────────────────────────────────────────────────────────
export const regionSchema = z.object({
  code: codeField,
  name: nameField,
});
export type RegionFormValues = z.infer<typeof regionSchema>;

// ── Districts ──────────────────────────────────────────────────────────
export const districtSchema = z.object({
  region_id: uuidField,
  code: codeField,
  vote_code: z.string().max(32).optional().or(z.literal("")),
  name: nameField,
  sort_order: z.coerce.number().int().min(0).max(9999).optional(),
});
export type DistrictFormValues = z.infer<typeof districtSchema>;

// ── EPAs ───────────────────────────────────────────────────────────────
export const epaSchema = z.object({
  district_id: uuidField,
  code: codeField,
  name: nameField,
});
export type EpaFormValues = z.infer<typeof epaSchema>;

// ── TAs ────────────────────────────────────────────────────────────────
export const taSchema = z.object({
  district_id: uuidField,
  code: codeField,
  name: nameField,
});
export type TaFormValues = z.infer<typeof taSchema>;

// ── GVHs ───────────────────────────────────────────────────────────────
export const gvhSchema = z.object({
  district_id: uuidField, // selection convenience only; server validates ta_id
  ta_id: uuidField,
  code: codeField,
  name: nameField,
});
export type GvhFormValues = z.infer<typeof gvhSchema>;

// ── Villages ───────────────────────────────────────────────────────────
export const villageSchema = z.object({
  district_id: uuidField,
  ta_id: uuidField,
  gvh_id: uuidField,
  code: codeField,
  name: nameField,
  section_ids: z.array(z.string().uuid()).optional(),
});
export type VillageFormValues = z.infer<typeof villageSchema>;

// ── Sections ───────────────────────────────────────────────────────────
export const sectionSchema = z.object({
  district_id: uuidField,
  epa_id: uuidField,
  code: codeField,
  name: nameField,
  village_ids: z.array(z.string().uuid()).optional(),
});
export type SectionFormValues = z.infer<typeof sectionSchema>;
