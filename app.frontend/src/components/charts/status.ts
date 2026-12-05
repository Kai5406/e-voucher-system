import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";
import { useTheme } from "@mui/material/styles";
import CheckCircleIcon from "@mui/icons-material/esm/CheckCircleOutline";
import ScheduleIcon from "@mui/icons-material/esm/Schedule";
import WarningIcon from "@mui/icons-material/esm/WarningAmberRounded";
import ErrorIcon from "@mui/icons-material/esm/ErrorOutline";
import RemoveIcon from "@mui/icons-material/esm/RemoveCircleOutline";

/**
 * What a colour means, the same everywhere on the console.
 *
 *   good      done, as it should be        green
 *   progress  under way, waiting on a step blue   (PMU, Nov 2026: pending is blue)
 *   warning   needs somebody to look        amber
 *   critical  a problem or a refusal        red
 *   neutral   closed, or not started        grey
 *
 * These never follow an office's brand colour: a donor's palette must not
 * turn "rejected" green. Each step was run through the colour-blindness
 * validator (dataviz skill) on the console's own light and dark surfaces;
 * one dark pair sits in the 6–8 band, so a tone always ships with its icon
 * and its words, never colour alone.
 */
export type StatusTone = "good" | "progress" | "warning" | "critical" | "neutral";

const LIGHT: Record<StatusTone, string> = {
  good: "#3aa655",
  progress: "#257de0",
  warning: "#f2a600",
  critical: "#b3261e",
  neutral: "#a3adb8",
};

const DARK: Record<StatusTone, string> = {
  good: "#4ab864",
  progress: "#4a95ee",
  warning: "#bf8600",
  critical: "#d0403a",
  neutral: "#5c6670",
};

/** Text in a tone: darker on light, so it reads at 4.5:1. */
const LIGHT_TEXT: Record<StatusTone, string> = {
  good: "#1f6e33",
  progress: "#1a5fae",
  warning: "#8a5a00",
  critical: "#9a1f19",
  neutral: "#5d6873",
};

const DARK_TEXT: Record<StatusTone, string> = {
  good: "#7fd492",
  progress: "#8dbcf5",
  warning: "#f2c25a",
  critical: "#f08a84",
  neutral: "#a8b2bc",
};

export const TONE_ICON: Record<StatusTone, ComponentType<SvgIconProps>> = {
  good: CheckCircleIcon,
  progress: ScheduleIcon,
  warning: WarningIcon,
  critical: ErrorIcon,
  neutral: RemoveIcon,
};

/** Fill and text colours for each tone, for the current light or dark mode. */
export function useStatusColors(): { fill: Record<StatusTone, string>; text: Record<StatusTone, string> } {
  const dark = useTheme().palette.mode === "dark";
  return { fill: dark ? DARK : LIGHT, text: dark ? DARK_TEXT : LIGHT_TEXT };
}

export interface StatusMeaning {
  label: string;
  tone: StatusTone;
}

/** Farmer validation, in pipeline order. */
export const VALIDATION_MEANING: Record<string, StatusMeaning> = {
  VALIDATED: { label: "Validated", tone: "good" },
  PENDING: { label: "Pending", tone: "progress" },
  REJECTED: { label: "Rejected", tone: "critical" },
  DEREGISTERED: { label: "Deregistered", tone: "neutral" },
};

/** Voucher life, in the order a voucher lives it. */
export const VOUCHER_MEANING: Record<string, StatusMeaning> = {
  REDEEMED: { label: "Redeemed", tone: "good" },
  PARTIALLY_REDEEMED: { label: "Partly redeemed", tone: "warning" },
  ISSUED: { label: "Issued, not yet redeemed", tone: "progress" },
  CANCELLED: { label: "Cancelled", tone: "critical" },
  EXPIRED: { label: "Expired", tone: "neutral" },
};

/** Validated farmers' allocation in the active season. */
export const ALLOCATION_MEANING: Record<string, StatusMeaning> = {
  FULL: { label: "Fully allocated", tone: "good" },
  PARTIAL: { label: "Partly allocated", tone: "warning" },
  NONE: { label: "Nothing allocated", tone: "neutral" },
};

/** Field-verified people against PMU's list. */
export const LIST_MEANING: Record<string, StatusMeaning> = {
  on_list: { label: "On the list", tone: "good" },
  to_check: { label: "To match", tone: "warning" },
  not_on_list: { label: "Not on the list", tone: "critical" },
};

/** The tone for a share that should be high: coverage, fingers, redemption. */
export function toneForShare(percent: number, thresholds = { good: 90, warning: 50 }): StatusTone {
  if (percent >= thresholds.good) return "good";
  if (percent >= thresholds.warning) return "warning";
  return "critical";
}
