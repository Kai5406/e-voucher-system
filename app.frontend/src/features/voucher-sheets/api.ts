import { api } from "../../lib/api";
import type { SheetFo, SheetPreviewResponse, SheetPrint } from "./types";

export async function listSheetFos(): Promise<{
  data: SheetFo[];
  meta: { fos: number; printable: number; why_not_printable: string };
}> {
  const { data } = await api.get<{
    data: SheetFo[];
    meta: { fos: number; printable: number; why_not_printable: string };
  }>("/v1/voucher-sheets");
  return data;
}

/**
 * What a sheet would contain. Records nothing.
 *
 * Looking is free on purpose: a preview that counted as a print would make the
 * print history useless, because every glance would look like a sheet leaving
 * the building.
 */
export async function previewSheet(foCode: string): Promise<SheetPreviewResponse> {
  const { data } = await api.get<SheetPreviewResponse>(
    `/v1/voucher-sheets/${encodeURIComponent(foCode)}`,
  );
  return data;
}

export async function listSheetPrints(foCode?: string): Promise<SheetPrint[]> {
  const { data } = await api.get<{ data: SheetPrint[] }>("/v1/voucher-sheets/prints", {
    params: foCode ? { fo_code: foCode } : {},
  });
  return data.data;
}

/**
 * Print the sheet. This writes a print record on the server.
 *
 * Not `downloadFile`, because this endpoint can refuse with a 422 and a
 * sentence the user needs to read — and a refusal arriving as a Blob reads as
 * "something went wrong", which is the least useful thing it could say. So the
 * blob is unwrapped and the message thrown as a plain `Error`.
 */
export async function printSheet(foCode: string, note?: string): Promise<void> {
  try {
    const response = await api.get<Blob>(
      `/v1/voucher-sheets/${encodeURIComponent(foCode)}/pdf`,
      { params: note ? { note } : {}, responseType: "blob" },
    );

    const url = URL.createObjectURL(response.data);
    const link = document.createElement("a");
    link.href = url;
    link.download = `voucher-sheet-${foCode.toLowerCase()}.pdf`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (err) {
    throw new Error(await refusalMessage(err));
  }
}

/**
 * Pull the server's sentence out of a blob error response.
 *
 * Axios hands back a Blob for every response when `responseType: "blob"`,
 * including the JSON one that carries the refusal.
 */
async function refusalMessage(err: unknown): Promise<string> {
  const fallback = "Could not print the sheet.";
  if (!err || typeof err !== "object" || !("response" in err)) return fallback;

  const body = (err as { response?: { data?: unknown } }).response?.data;
  if (!(body instanceof Blob)) {
    const message = (body as { message?: string } | undefined)?.message;
    return message ?? fallback;
  }

  try {
    const parsed = JSON.parse(await body.text()) as { message?: string };
    return parsed.message ?? fallback;
  } catch {
    return fallback;
  }
}
