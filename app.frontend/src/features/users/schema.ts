import { z } from "zod";

export interface UserFormValues {
  name: string;
  email: string;
  roles: string[];
  password: string;
}

/**
 * Shared by Create and Edit. On create the password is required; on edit a
 * blank password means "keep current". Single source of truth for the form.
 */
export function userSchema(mode: "create" | "edit") {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    email: z.string().min(1, "Email is required").email("Enter a valid email"),
    roles: z.array(z.string()).min(1, "Pick at least one role"),
    password:
      mode === "create"
        ? z.string().min(8, "At least 8 characters")
        : z.string().refine((value) => value === "" || value.length >= 8, "At least 8 characters"),
  });
}
