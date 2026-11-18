import { z } from "zod";
import { USER_TYPES, type UserType } from "./types";

export interface UserFormValues {
  name: string;
  email: string;
  user_type: UserType;
  roles: string[];
  password: string;
  /** "" for none. */
  working_district_id: string;
  /** Office ids ticked on the form. */
  offices: string[];
}

/**
 * Shared by Create and Edit. On create the password is required; on edit a
 * blank password means "keep current". Single source of truth for the form.
 */
export function userSchema(mode: "create" | "edit") {
  return z.object({
    name: z.string().min(1, "Name is required").max(255),
    email: z.string().min(1, "Email is required").email("Enter a valid email address"),
    user_type: z.enum(USER_TYPES as [UserType, ...UserType[]], {
      message: "Select a user type",
    }),
    roles: z.array(z.string()).min(1, "Select at least one role"),
    working_district_id: z.string(),
    offices: z.array(z.string()),
    password:
      mode === "create"
        ? z.string().min(8, "At least 8 characters")
        : z.string().refine((value) => value === "" || value.length >= 8, "At least 8 characters"),
  });
}
