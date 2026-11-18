import { api } from "../../lib/api";
import type { Office } from "../../types/auth";

export interface BrandFields {
  programme_line: string;
  tagline: string;
  donor_name: string;
  primary_color: string;
  accent_color: string;
}

export async function getOfficeBrand(): Promise<Office> {
  const { data } = await api.get<{ data: Office }>("/v1/office/brand");
  return data.data;
}

/** An empty field puts that part back to the default. */
export async function updateOfficeBrand(fields: BrandFields): Promise<Office> {
  const { data } = await api.put<{ data: Office }>("/v1/office/brand", fields);
  return data.data;
}

export async function uploadDonorLogo(file: File): Promise<Office> {
  const form = new FormData();
  form.append("logo", file);
  const { data } = await api.post<{ data: Office }>("/v1/office/brand/logo", form);
  return data.data;
}

export async function removeDonorLogo(): Promise<Office> {
  const { data } = await api.delete<{ data: Office }>("/v1/office/brand/logo");
  return data.data;
}
