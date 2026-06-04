import type { ReactNode } from "react";
import { Box, FormHelperText, FormLabel } from "@mui/material";

interface FormFieldProps {
  label: string;
  required?: boolean;
  error?: string;
  hint?: ReactNode;
  /** Skip rendering the label (still rendered for screen readers via aria-label upstream). */
  hideLabel?: boolean;
  children: ReactNode;
}

/**
 * shadcn-style field: label on top, compact control, helper/error below.
 * The control (a size="small" TextField/Select with `hiddenLabel`) is passed
 * as children. This is the standard form field for every resource.
 *
 * Set `hideLabel` when the surrounding `FormSection` already explains the
 * field — useful inside Roles + Status sections where the section title +
 * description are the label.
 */
export default function FormField({
  label,
  required,
  error,
  hint,
  hideLabel,
  children,
}: FormFieldProps) {
  return (
    <Box>
      {!hideLabel && (
        <FormLabel
          sx={{
            display: "block",
            mb: 0.75,
            fontSize: 13,
            fontWeight: 600,
            color: "text.primary",
            "&.Mui-focused": { color: "text.primary" },
          }}
        >
          {label}
          {required && (
            <Box component="span" sx={{ color: "error.main", ml: 0.25 }}>
              *
            </Box>
          )}
        </FormLabel>
      )}
      {children}
      {(error || hint) && (
        <FormHelperText error={Boolean(error)} sx={{ mx: 0, mt: 0.5 }}>
          {error ?? hint}
        </FormHelperText>
      )}
    </Box>
  );
}
