import FactCheckIcon from "@mui/icons-material/esm/FactCheck";
import type { ResourceConfig } from "../../resources/types";
import RosterListPage from "./pages/RosterListPage";
import RosterViewPage from "./pages/RosterViewPage";

/**
 * PMU's official beneficiary list.
 *
 * Sits in Registration, next to Groups and Farmers, because that is the job it
 * belongs to: this is the list the enrolment is being married up against. It
 * is not a register of entitlement — a line on PMU's list grants nothing until
 * a real, enrolled beneficiary is bound to it.
 */
export const rosterResource: ResourceConfig = {
  name: "roster",
  routeBase: "roster",
  label: { singular: "Beneficiary list", plural: "Beneficiary list" },
  icon: FactCheckIcon,
  navGroup: "registration",
  navSort: 3,
  permissions: ["roster.view"],
  pages: {
    list: RosterListPage,
    view: RosterViewPage,
  },
};
