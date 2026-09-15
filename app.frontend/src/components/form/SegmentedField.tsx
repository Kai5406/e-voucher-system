import type { ComponentType, ReactNode } from "react";
import { Box, FormHelperText, FormLabel, Stack, Typography, type SvgIconProps } from "@mui/material";

export interface SegmentedOption<V extends string = string> {
  value: V;
  label: string;
  /** Optional helper text under the option label. */
  description?: ReactNode;
  /** Optional icon shown next to the label. */
  icon?: ComponentType<SvgIconProps>;
  /** Optional tone — colors the selected state. */
  tone?: "primary" | "success" | "warning" | "error" | "neutral";
}

interface SegmentedFieldProps<V extends string> {
  label: string;
  value: V | "";
  onChange: (next: V) => void;
  options: SegmentedOption<V>[];
  required?: boolean;
  error?: string;
  hint?: ReactNode;
  /** Hide the FormLabel (use for nested contexts). */
  hideLabel?: boolean;
  /** Compact horizontal pills vs. card-style rows. Default "pill". */
  variant?: "pill" | "card";
  /** Read-only: the current value stays shown, nothing can be picked. */
  disabled?: boolean;
}

const TONES = {
  primary: { bg: "#006eb6", fg: "#fff", border: "#006eb6" },
  success: { bg: "#006eb6", fg: "#fff", border: "#006eb6" },
  warning: { bg: "#f9a825", fg: "#1c1c1c", border: "#f9a825" },
  error: { bg: "#c62828", fg: "#fff", border: "#c62828" },
  neutral: { bg: "#37474f", fg: "#fff", border: "#37474f" },
};

/**
 * Premium enum picker — replaces `<TextField select>` for short option lists
 * (2–4 choices). Renders as either:
 *   - pill  (default): a row of round-cornered toggles. Quick, compact.
 *   - card: a stacked column of fuller option cards with descriptions. Use
 *           when each choice carries weight (status changes, types).
 *
 * Drives from controlled value/onChange, designed to plug into react-hook-form
 * Controller seamlessly.
 */
export default function SegmentedField<V extends string>({
  label,
  value,
  onChange,
  options,
  required,
  error,
  hint,
  hideLabel,
  variant = "pill",
  disabled = false,
}: SegmentedFieldProps<V>) {
  const pick = (next: V) => {
    if (!disabled) onChange(next);
  };

  return (
    <Box sx={disabled ? { opacity: 0.6, pointerEvents: "none" } : undefined} aria-disabled={disabled || undefined}>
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

      {variant === "pill" ? (
        <Stack direction="row" sx={{ flexWrap: "wrap", gap: 0.75 }}>
          {options.map((opt) => {
            const active = value === opt.value;
            const tone = TONES[opt.tone ?? "primary"];
            const Icon = opt.icon;
            return (
              <Box
                key={opt.value}
                role="button"
                tabIndex={disabled ? -1 : 0}
                onClick={() => pick(opt.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    pick(opt.value);
                  }
                }}
                sx={{
                  px: 1.75,
                  py: 0.875,
                  borderRadius: 999,
                  fontSize: 12.5,
                  fontWeight: 600,
                  cursor: "pointer",
                  display: "inline-flex",
                  alignItems: "center",
                  gap: 0.625,
                  border: 1,
                  bgcolor: active ? tone.bg : "background.paper",
                  color: active ? tone.fg : "text.secondary",
                  borderColor: active ? tone.border : "divider",
                  transition: "background-color .12s ease, border-color .12s ease, color .12s ease",
                  outline: "none",
                  "&:hover": active
                    ? undefined
                    : { bgcolor: "rgba(0,110,182,0.06)", borderColor: "primary.light", color: "text.primary" },
                  "&:focus-visible": {
                    boxShadow: `0 0 0 3px ${tone.bg}33`,
                  },
                }}
              >
                {Icon && <Icon sx={{ fontSize: 14 }} />}
                {opt.label}
              </Box>
            );
          })}
        </Stack>
      ) : (
        <Stack spacing={1}>
          {options.map((opt) => {
            const active = value === opt.value;
            const tone = TONES[opt.tone ?? "primary"];
            const Icon = opt.icon;
            return (
              <Box
                key={opt.value}
                role="button"
                tabIndex={disabled ? -1 : 0}
                onClick={() => pick(opt.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    pick(opt.value);
                  }
                }}
                sx={{
                  px: 2,
                  py: 1.5,
                  borderRadius: 2,
                  cursor: "pointer",
                  border: 2,
                  borderColor: active ? tone.border : "divider",
                  bgcolor: active ? `${tone.bg}10` : "background.paper",
                  transition: "background-color .12s ease, border-color .12s ease",
                  display: "flex",
                  alignItems: "center",
                  gap: 1.5,
                  outline: "none",
                  "&:hover": active ? undefined : { borderColor: "primary.light", bgcolor: "rgba(0,110,182,0.03)" },
                  "&:focus-visible": { boxShadow: `0 0 0 3px ${tone.bg}33` },
                }}
              >
                <Box
                  sx={{
                    width: 18,
                    height: 18,
                    borderRadius: "50%",
                    border: 2,
                    borderColor: active ? tone.border : "divider",
                    display: "grid",
                    placeItems: "center",
                    flexShrink: 0,
                  }}
                >
                  {active && (
                    <Box
                      sx={{ width: 8, height: 8, borderRadius: "50%", bgcolor: tone.bg }}
                    />
                  )}
                </Box>
                {Icon && (
                  <Icon sx={{ fontSize: 18, color: active ? tone.bg : "text.disabled" }} />
                )}
                <Box sx={{ minWidth: 0, lineHeight: 1.3 }}>
                  <Typography sx={{ fontSize: 13.5, fontWeight: 600, color: "text.primary" }}>
                    {opt.label}
                  </Typography>
                  {opt.description && (
                    <Typography
                      sx={{ fontSize: 12, color: "text.secondary", mt: 0.25, lineHeight: 1.4 }}
                    >
                      {opt.description}
                    </Typography>
                  )}
                </Box>
              </Box>
            );
          })}
        </Stack>
      )}

      {(error || hint) && (
        <FormHelperText error={Boolean(error)} sx={{ mx: 0, mt: 0.75 }}>
          {error ?? hint}
        </FormHelperText>
      )}
    </Box>
  );
}
