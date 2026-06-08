import { api } from "./api";

/**
 * Fetch a file from a protected API endpoint and trigger a browser download.
 *
 * Direct `<a href>` won't work because Sanctum needs the `Authorization`
 * bearer in the request header; the browser can't add that on a plain link.
 * So we GET the URL with axios (which uses the auth interceptor), wrap the
 * response as a Blob, and synthesize a one-shot anchor click.
 *
 * Pass empty / falsy values out of `params` so the URL stays clean.
 */
export async function downloadFile(
  path: string,
  filename: string,
  params: Record<string, string | number | undefined | null> = {},
): Promise<void> {
  const cleaned: Record<string, string | number> = {};
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== "") cleaned[k] = v;
  });

  const response = await api.get<Blob>(path, { params: cleaned, responseType: "blob" });
  const url = URL.createObjectURL(response.data);
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  // The blob URL holds memory until revoked; defer so the click can resolve.
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Date stamp suffix for export filenames, e.g. "2026-06-05". */
export function todayStamp(): string {
  const d = new Date();
  return [
    d.getFullYear(),
    String(d.getMonth() + 1).padStart(2, "0"),
    String(d.getDate()).padStart(2, "0"),
  ].join("-");
}
