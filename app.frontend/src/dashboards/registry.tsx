import DashboardIcon from "@mui/icons-material/esm/Dashboard";
import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import GroupsIcon from "@mui/icons-material/esm/Groups";
import FactCheckIcon from "@mui/icons-material/esm/FactCheck";
import type { DashboardConfig } from "./types";
import OverviewDashboard from "./overview/OverviewDashboard";
import VouchersDashboard from "./vouchers/VouchersDashboard";
import OperationsDashboard from "./operations/OperationsDashboard";
import VerificationDashboard from "./verification/VerificationDashboard";

/**
 * Dashboards registry. Each entry declares the permission a user needs to
 * see it; admin sees all via Gate::before. To restrict a dashboard further
 * (e.g. only allocators see the Vouchers dashboard) add a finer-grained
 * permission to the catalog and gate on it here.
 */
export const dashboards: DashboardConfig[] = [
  {
    id: "verification",
    label: "Verification",
    description: "The verification exercise, district by district.",
    icon: FactCheckIcon,
    permissions: ["dashboards.view"],
    component: VerificationDashboard,
  },
  {
    id: "overview",
    label: "Overview",
    description: "Programme overview at a glance.",
    icon: DashboardIcon,
    permissions: ["dashboards.view"],
    component: OverviewDashboard,
  },
  {
    id: "vouchers",
    label: "Vouchers",
    description: "Voucher allocation and redemption insights.",
    icon: ConfirmationNumberIcon,
    permissions: ["vouchers.allocate"],
    component: VouchersDashboard,
  },
  {
    id: "operations",
    label: "Operations",
    description: "Group registration and validation pipeline.",
    icon: GroupsIcon,
    permissions: ["farmers.validate"],
    component: OperationsDashboard,
  },
];
