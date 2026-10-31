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
    question: "How is programme reach distributed across districts?",
    category: "Reach",
    accent: "#006eb6",
    icon: PublicIcon,
  },
  {
    slug: "voucher-funnel",
    name: "Voucher Funnel",
    question: "Of the registered farmers, how many have reached redemption?",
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
    question: "What is the validation backlog in each district?",
    category: "Operations",
    accent: "#6a1b9a",
    icon: VerifiedIcon,
  },
];
