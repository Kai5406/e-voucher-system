import { describe, expect, it } from "vitest";
import { zodResolver } from "@hookform/resolvers/zod";
import type { ZodType } from "zod";
import {
  districtSchema,
  epaSchema,
  gvhSchema,
  regionSchema,
  sectionSchema,
  taSchema,
  villageSchema,
} from "../admin-units/schemas";
import { dealerSchema } from "../dealers/schema";
import { farmerSchema } from "../farmers/schema";
import { groupSchema } from "../groups/schema";
import { packageSchema } from "../packages/schema";
import { seasonSchema } from "../seasons/schema";
import { userSchema } from "../users/schema";
import { groupVoucherSchema, voucherSchema } from "../vouchers/schema";

/**
 * Every form in the console validates through `zodResolver`. For months the
 * resolver could not read the errors the installed Zod produced, so the
 * first invalid field on any form threw an uncaught ZodError instead of
 * showing a message under the field. This pins the contract: bad input
 * comes back as field errors, never as an exception.
 */
const schemas: Record<string, ZodType> = {
  region: regionSchema,
  district: districtSchema,
  epa: epaSchema,
  ta: taSchema,
  gvh: gvhSchema,
  village: villageSchema,
  section: sectionSchema,
  dealer: dealerSchema(),
  farmer: farmerSchema(),
  group: groupSchema(),
  package: packageSchema(),
  season: seasonSchema(),
  "user (create)": userSchema("create"),
  "user (edit)": userSchema("edit"),
  voucher: voucherSchema(),
  "group voucher": groupVoucherSchema(),
};

async function resolve(schema: ZodType, values: Record<string, unknown>) {
  return zodResolver(schema as never)(values, {}, { fields: {}, shouldUseNativeValidation: false });
}

describe("form resolvers", () => {
  it.each(Object.entries(schemas))("%s: an empty form comes back as field errors, not a throw", async (_, schema) => {
    const result = await resolve(schema, {});
    expect(Object.keys(result.errors).length).toBeGreaterThan(0);
  });

  it("farmer: a national ID that is not eight letters or numbers names the field", async () => {
    const result = await resolve(farmerSchema(), { national_id: "abc" });
    expect(result.errors).toHaveProperty("national_id");
    expect(String((result.errors as Record<string, { message?: string }>).national_id?.message)).toContain("8");
  });

  it("farmer: a valid national ID is upper-cased on the way out, the way the server stores it", async () => {
    const result = await resolve(farmerSchema(), {
      group_id: "g1",
      full_name: "Tamara Nyirenda",
      national_id: " ln000001 ",
      phone: "0999100001",
      language: "",
      gender: "F",
      age: 41,
      household_size: 4,
      farm_size_ha: null,
      disability_status: "NONE",
      thumb_ref: "",
      biometric_ref: "",
      office_role: "",
      ta_id: "",
      gvh_id: "",
      village_id: "",
      section_id: "",
      validation_status: "PENDING",
    });
    expect(result.errors).toEqual({});
    expect((result.values as { national_id: string }).national_id).toBe("LN000001");
  });
});
