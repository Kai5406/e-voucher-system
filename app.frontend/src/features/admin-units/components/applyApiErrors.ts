import axios from "axios";
import type { FieldValues, Path, UseFormSetError } from "react-hook-form";

/**
 * Translate a Laravel 422 / generic error envelope into RHF field errors +
 * a top-level message. Returns the banner string; mutates RHF errors in place.
 */
export function applyApiErrors<T extends FieldValues>(
  err: unknown,
  setError: UseFormSetError<T>,
  fallback = "Could not save.",
): string {
  if (!axios.isAxiosError(err)) return "Unexpected error. Please try again.";
  const data = err.response?.data as
    | { message?: string; errors?: Record<string, string[]> }
    | undefined;
  if (data?.errors) {
    Object.entries(data.errors).forEach(([field, messages]) => {
      setError(field as Path<T>, { message: messages[0] });
    });
  }
  return data?.message ?? fallback;
}
