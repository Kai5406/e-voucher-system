import type { ComponentType } from "react";
import type { SvgIconProps } from "@mui/material";
import PublicIcon from "@mui/icons-material/esm/Public";
import FilterAltIcon from "@mui/icons-material/esm/FilterAlt";
import EmojiEventsIcon from "@mui/icons-material/esm/EmojiEvents";
import VerifiedIcon from "@mui/icons-material/esm/Verified";

export type ReportCategory = "Reach" | "Operations";

export interface ReportSpec {
  slug: string;
  name: string;
  /** One sentence describing the question this report answers. */
  question: string;
  category: ReportCategory;
  /** Accent color used in the library tile and the report's headline ribbon. */
  accent: string;
  icon: ComponentType<SvgIconProps>;
}

/**
 * The reports library. To add a report:
 *   1. Add an entry here (slug + accent + tile copy).
 *   2. Add a backend endpoint + types + API call.
 *   3. Add a Report page component + AppRoutes entry.
 */
export const reports: ReportSpec[] = [
  {
    slug: "district-reach",
    name: "District Reach",
    question: "Where is the programme landing — and where is it strongest?",
    category: "Reach",
    accent: "#2e7d32",
    icon: PublicIcon,
  },
  {
    slug: "voucher-funnel",
    name: "Voucher Funnel",
    question: "Of farmers we registered, how many made it to redemption?",
    category: "Reach",
    accent: "#f9a825",
    icon: FilterAltIcon,
  },
  {
    slug: "dealer-scorecard",
    name: "Dealer Scorecard",
    question: "Which agro-dealers are redeeming the most vouchers?",
    category: "Operations",
    accent: "#1565c0",
    icon: EmojiEventsIcon,
  },
  {
    slug: "validation-pipeline",
    name: "Validation Pipeline",
    question: "What's the validation backlog look like across districts?",
    category: "Operations",
    accent: "#6a1b9a",
    icon: VerifiedIcon,
  },
];
